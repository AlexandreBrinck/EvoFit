<?php

// Conexao centralizada com o banco MySQL (evfit).
// Todas as funcionalidades do sistema devem reutilizar getConexao()
// em vez de abrir conexoes proprias.

// Fuso horario da aplicacao. Definido aqui (e nao so no php.ini) porque o
// XAMPP vem com date.timezone=Europe/Berlin: sem isto, o PHP e o MySQL
// discordariam sobre "agora" e "hoje" (validacoes de data, geracao de
// mensalidades, frequencia). A sessao do MySQL recebe o mesmo deslocamento
// em getConexao(), para CURDATE()/NOW() baterem com date() do PHP.
const FUSO_HORARIO_APLICACAO = 'America/Sao_Paulo';
date_default_timezone_set(FUSO_HORARIO_APLICACAO);

function getConexao(): PDO
{
    static $pdo = null;

    if ($pdo === null) {
        $host = 'localhost';
        $dbname = 'evfit';
        $usuario = 'root';
        $senha = '';
        $charset = 'utf8mb4';

        $dsn = "mysql:host={$host};dbname={$dbname};charset={$charset}";

        try {
            $pdo = new PDO($dsn, $usuario, $senha, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]);
            $pdo->exec("SET time_zone = '" . (new DateTime())->format('P') . "'");
        } catch (PDOException $e) {
            error_log('Erro de conexao com o banco evfit: ' . $e->getMessage());
            http_response_code(500);
            die('Erro ao conectar ao banco de dados. Tente novamente mais tarde.');
        }
    }

    return $pdo;
}
