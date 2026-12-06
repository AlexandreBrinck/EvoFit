<?php

require_once __DIR__ . '/../config/database.php';

// Limite de tentativas de login e de cadastro de academia (protecao contra
// forca bruta e criacao de contas em massa). As tentativas ficam na tabela
// tentativas_login.
//
// Regra: LIMITE_FALHAS_POR_EMAIL falhas para o mesmo e-mail OU
// LIMITE_FALHAS_POR_IP falhas do mesmo IP, dentro de
// JANELA_TENTATIVAS_MINUTOS, bloqueiam novas tentativas por
// BLOQUEIO_TENTATIVAS_MINUTOS (contados a partir da falha que atingiu o
// limite). Tentativas feitas durante o bloqueio sao recusadas sem
// verificar senha e sem serem registradas.
// No cadastro vale tambem um teto de academias criadas por IP por hora.

const LIMITE_FALHAS_POR_EMAIL = 5;
const LIMITE_FALHAS_POR_IP = 20;
const JANELA_TENTATIVAS_MINUTOS = 15;
const BLOQUEIO_TENTATIVAS_MINUTOS = 15;
const LIMITE_CADASTROS_POR_IP_HORA = 3;

const MENSAGEM_MUITAS_TENTATIVAS = 'Muitas tentativas. Tente novamente em alguns minutos.';

// So REMOTE_ADDR: cabecalhos como X-Forwarded-For podem ser forjados pelo
// proprio cliente.
function ipCliente(): string
{
    return substr((string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0'), 0, 45);
}

function normalizarEmailTentativa(string $email): string
{
    return mb_substr(mb_strtolower(trim($email)), 0, 150);
}

// Datas (timestamp) das falhas recentes de um e-mail ou IP, da mais
// recente para a mais antiga. Olha para tras o suficiente para cobrir a
// janela de contagem mais o tempo de bloqueio.
function falhasRecentes(string $tipo, string $coluna, string $valor): array
{
    $minutos = JANELA_TENTATIVAS_MINUTOS + BLOQUEIO_TENTATIVAS_MINUTOS;
    $stmt = getConexao()->prepare(
        "SELECT UNIX_TIMESTAMP(data_hora) FROM tentativas_login
         WHERE tipo = ? AND $coluna = ? AND sucesso = 0
           AND data_hora >= NOW() - INTERVAL ? MINUTE
         ORDER BY data_hora DESC"
    );
    $stmt->bindValue(1, $tipo);
    $stmt->bindValue(2, $valor);
    $stmt->bindValue(3, $minutos, PDO::PARAM_INT);
    $stmt->execute();

    return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
}

// Verdadeiro se alguma falha atingiu o limite dentro da janela e o
// bloqueio iniciado por ela ainda nao terminou.
function limiteAtingido(array $timestampsDesc, int $limite): bool
{
    $agora = time();
    $janela = JANELA_TENTATIVAS_MINUTOS * 60;
    $bloqueio = BLOQUEIO_TENTATIVAS_MINUTOS * 60;

    foreach ($timestampsDesc as $i => $momento) {
        if ($momento + $bloqueio <= $agora) {
            break; // falhas mais antigas nao podem mais bloquear
        }

        $falhasNaJanela = 0;
        foreach (array_slice($timestampsDesc, $i) as $anterior) {
            if ($anterior <= $momento - $janela) {
                break;
            }
            $falhasNaJanela++;
        }

        if ($falhasNaJanela >= $limite) {
            return true;
        }
    }

    return false;
}

function tentativasBloqueadas(string $tipo, string $email, string $ip): bool
{
    $email = normalizarEmailTentativa($email);

    if ($email !== '' && limiteAtingido(falhasRecentes($tipo, 'email', $email), LIMITE_FALHAS_POR_EMAIL)) {
        return true;
    }

    if (limiteAtingido(falhasRecentes($tipo, 'ip', $ip), LIMITE_FALHAS_POR_IP)) {
        return true;
    }

    if ($tipo === 'cadastro') {
        $stmt = getConexao()->prepare(
            "SELECT COUNT(*) FROM tentativas_login
             WHERE tipo = 'cadastro' AND ip = ? AND sucesso = 1
               AND data_hora >= NOW() - INTERVAL 1 HOUR"
        );
        $stmt->execute([$ip]);
        if ((int) $stmt->fetchColumn() >= LIMITE_CADASTROS_POR_IP_HORA) {
            return true;
        }
    }

    return false;
}

function registrarTentativa(string $tipo, string $email, string $ip, bool $sucesso): void
{
    $pdo = getConexao();
    $stmt = $pdo->prepare('INSERT INTO tentativas_login (tipo, email, ip, sucesso) VALUES (?, ?, ?, ?)');
    $emailNormalizado = normalizarEmailTentativa($email);
    $stmt->execute([$tipo, $emailNormalizado !== '' ? $emailNormalizado : null, $ip, $sucesso ? 1 : 0]);

    // Limpeza: o historico so e necessario para as janelas acima.
    $pdo->exec('DELETE FROM tentativas_login WHERE data_hora < NOW() - INTERVAL 1 DAY');
}

// Login com sucesso apaga as falhas anteriores daquele e-mail.
function limparFalhasDoEmail(string $tipo, string $email): void
{
    $stmt = getConexao()->prepare('DELETE FROM tentativas_login WHERE tipo = ? AND email = ? AND sucesso = 0');
    $stmt->execute([$tipo, normalizarEmailTentativa($email)]);
}
