-- ============================================================
-- EvoFit - Sistema de Gestao para Academias
-- Schema principal do banco de dados
-- ============================================================
-- Engine: InnoDB (necessario para suporte a chaves estrangeiras)
-- Charset: utf8mb4 (suporte completo a acentuacao e emojis)
--
-- Este script usa CREATE TABLE IF NOT EXISTS de forma proposital:
-- ele NUNCA derruba tabelas existentes (sem DROP TABLE), para nao
-- colocar em risco dados ja cadastrados em execucoes futuras.
--
-- Nao ha dados ficticios/seed neste arquivo. Apenas estrutura.
--
-- Multi-academia: cada academia tem seus proprios dados. As tabelas
-- "raiz" (usuarios, alunos, planos, exercicios) possuem academia_id;
-- as demais herdam a academia pelo registro pai (ex.: mensalidades ->
-- aluno_planos -> alunos.academia_id). O isolamento e garantido pela
-- aplicacao, que filtra toda consulta pela academia da sessao.
--
-- Bancos criados antes do modelo multi-academia devem ser atualizados
-- com database/migrations/001_multi_academia.sql (nao com este arquivo).
-- ============================================================

CREATE DATABASE IF NOT EXISTS evfit
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE evfit;

-- ============================================================
-- MODULO: ACADEMIAS
-- ============================================================
-- Cada academia e uma conta independente no sistema. Criada pela
-- pagina publica de cadastro, junto com o seu primeiro administrador.
-- CNPJ e opcional; quando informado e unico (o indice UNIQUE aceita
-- varios NULL). Armazenado formatado (00.000.000/0000-00).
CREATE TABLE IF NOT EXISTS academias (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nome            VARCHAR(150) NOT NULL,
    cnpj            VARCHAR(18) NULL,
    email           VARCHAR(150) NULL,
    telefone        VARCHAR(20) NULL,
    endereco        VARCHAR(255) NULL,
    status          ENUM('ativa', 'inativa') NOT NULL DEFAULT 'ativa',
    data_cadastro   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

    UNIQUE KEY uq_academias_cnpj (cnpj)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ============================================================
-- MODULO: USUARIOS E PERMISSOES
-- ============================================================
-- Usuarios do sistema (administrador, recepcionista, instrutor).
-- Alunos NAO sao usuarios do sistema - sao cadastros geridos por
-- estes usuarios (ver tabela `alunos`).
--
-- Decisao: perfil como ENUM em vez de tabela `perfis` separada.
-- O projeto define apenas 3 perfis fixos; uma
-- estrutura N:N de permissoes granulares seria complexidade
-- desnecessaria neste momento.
--
-- O e-mail e unico no sistema todo (nao por academia), pois o login e
-- feito apenas com e-mail e senha.
CREATE TABLE IF NOT EXISTS usuarios (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    academia_id     INT UNSIGNED NOT NULL,
    nome            VARCHAR(150) NOT NULL,
    email           VARCHAR(150) NOT NULL,
    senha_hash      VARCHAR(255) NOT NULL COMMENT 'Gerado com password_hash() do PHP - nunca texto puro',
    perfil          ENUM('admin', 'recepcionista', 'instrutor') NOT NULL,
    status          ENUM('ativo', 'inativo') NOT NULL DEFAULT 'ativo',
    data_cadastro   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    ultimo_login    DATETIME NULL,

    UNIQUE KEY uq_usuarios_email (email),
    KEY idx_usuarios_academia (academia_id, perfil, status),

    CONSTRAINT fk_usuarios_academia
        FOREIGN KEY (academia_id) REFERENCES academias(id)
        ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ============================================================
-- MODULO: SEGURANCA DO ACESSO
-- ============================================================
-- Tentativas de login e de cadastro de academia, usadas para limitar
-- ataques de forca bruta e criacao de contas em massa
-- (includes/limite_tentativas.php). Nao tem academia_id: a tentativa
-- acontece antes de existir uma sessao. O e-mail e o informado no
-- formulario (pode nem existir no sistema). Registros com mais de um dia
-- sao apagados automaticamente pela aplicacao.
CREATE TABLE IF NOT EXISTS tentativas_login (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tipo            ENUM('login', 'cadastro') NOT NULL,
    email           VARCHAR(150) NULL,
    ip              VARCHAR(45) NOT NULL COMMENT 'IPv4 ou IPv6 (REMOTE_ADDR)',
    data_hora       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    sucesso         TINYINT(1) NOT NULL DEFAULT 0,

    KEY idx_tentativas_email (tipo, email, data_hora),
    KEY idx_tentativas_ip (tipo, ip, data_hora),
    KEY idx_tentativas_data (data_hora)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ============================================================
-- MODULO: ALUNOS
-- ============================================================
-- O CPF e unico POR ACADEMIA: a mesma pessoa pode ser aluna de duas
-- academias diferentes, mas nao pode ser cadastrada duas vezes na mesma.
CREATE TABLE IF NOT EXISTS alunos (
    id                          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    academia_id                 INT UNSIGNED NOT NULL,
    nome_completo               VARCHAR(150) NOT NULL,
    cpf                         VARCHAR(14) NOT NULL,
    telefone                    VARCHAR(20) NULL,
    email                       VARCHAR(150) NULL,
    data_nascimento             DATE NULL,
    endereco                    VARCHAR(255) NULL,
    foto                        VARCHAR(255) NULL COMMENT 'Caminho relativo do arquivo de foto',
    contato_emergencia_nome     VARCHAR(150) NULL,
    contato_emergencia_telefone VARCHAR(20) NULL,
    status                      ENUM('ativo', 'inativo') NOT NULL DEFAULT 'ativo',
    observacoes                 TEXT NULL,
    data_cadastro               DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    cadastrado_por              INT UNSIGNED NULL COMMENT 'Usuario (recepcionista/admin) que cadastrou o aluno',

    UNIQUE KEY uq_alunos_academia_cpf (academia_id, cpf),
    KEY idx_alunos_status (status),
    KEY idx_alunos_academia_status (academia_id, status),

    CONSTRAINT fk_alunos_academia
        FOREIGN KEY (academia_id) REFERENCES academias(id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_alunos_cadastrado_por
        FOREIGN KEY (cadastrado_por) REFERENCES usuarios(id)
        ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ============================================================
-- MODULO: PLANOS E FINANCEIRO
-- ============================================================
CREATE TABLE IF NOT EXISTS planos (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    academia_id     INT UNSIGNED NOT NULL,
    nome            VARCHAR(100) NOT NULL,
    descricao       TEXT NULL,
    valor           DECIMAL(10,2) NOT NULL,
    duracao_dias    INT UNSIGNED NOT NULL COMMENT 'Duracao do ciclo do plano em dias (ex: 30, 90, 365)',
    status          ENUM('ativo', 'inativo') NOT NULL DEFAULT 'ativo',

    KEY idx_planos_academia (academia_id, status),

    CONSTRAINT fk_planos_academia
        FOREIGN KEY (academia_id) REFERENCES academias(id)
        ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Historico de planos contratados por aluno.
-- Decisao: em vez de gravar plano_id direto em `alunos`, esta tabela
-- associativa permite que o aluno troque de plano ao longo do tempo
-- sem perder o historico anterior (mesmo principio aplicado a treinos).
CREATE TABLE IF NOT EXISTS aluno_planos (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    aluno_id        INT UNSIGNED NOT NULL,
    plano_id        INT UNSIGNED NOT NULL,
    data_inicio     DATE NOT NULL,
    data_fim        DATE NULL,
    status          ENUM('ativo', 'encerrado') NOT NULL DEFAULT 'ativo',

    KEY idx_aluno_planos_aluno (aluno_id),
    KEY idx_aluno_planos_plano (plano_id),
    KEY idx_aluno_planos_status (status),

    CONSTRAINT fk_aluno_planos_aluno
        FOREIGN KEY (aluno_id) REFERENCES alunos(id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_aluno_planos_plano
        FOREIGN KEY (plano_id) REFERENCES planos(id)
        ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Mensalidades geradas a partir de uma contratacao de plano.
-- Decisao: `status` fica armazenado (nao apenas calculado on-the-fly)
-- para agilizar dashboard/alertas/relatorios, mas deve ser recalculado
-- pela aplicacao com base em data_vencimento e nos pagamentos vinculados
-- sempre que a mensalidade for consultada/atualizada, para nunca exibir
-- dado desatualizado.
CREATE TABLE IF NOT EXISTS mensalidades (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    aluno_plano_id  INT UNSIGNED NOT NULL,
    valor           DECIMAL(10,2) NOT NULL,
    competencia     DATE NOT NULL COMMENT 'Mes/ano de referencia da mensalidade',
    data_vencimento DATE NOT NULL,
    ciclo_inicio    DATE NULL COMMENT 'Inicio do ciclo do plano (somente cobrancas geradas automaticamente)',
    status          ENUM('em_dia', 'pendente', 'vencida', 'cancelada') NOT NULL DEFAULT 'pendente',
    data_criacao    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    motivo_cancelamento VARCHAR(255) NULL,
    data_cancelamento   DATETIME NULL,
    cancelado_por       INT UNSIGNED NULL,

    KEY idx_mensalidades_aluno_plano (aluno_plano_id),
    KEY idx_mensalidades_vencimento (data_vencimento),
    KEY idx_mensalidades_status (status),
    -- Uma cobranca automatica por ciclo do plano (NULL = cobranca manual,
    -- nao entra na unicidade).
    UNIQUE KEY uq_mensalidades_ciclo (aluno_plano_id, ciclo_inicio),
    KEY idx_mensalidades_cancelado_por (cancelado_por),

    CONSTRAINT fk_mensalidades_aluno_plano
        FOREIGN KEY (aluno_plano_id) REFERENCES aluno_planos(id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_mensalidades_cancelado_por
        FOREIGN KEY (cancelado_por) REFERENCES usuarios(id)
        ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Pagamentos vinculados a uma mensalidade.
-- Decisao: suporta pagamentos parciais - uma mensalidade pode ter
-- varias linhas de pagamento; SUM(valor_pago) determina a quitacao.
-- Nao ha aluno_id aqui de proposito (evita duplicacao - o aluno ja
-- e acessivel via mensalidade_id -> aluno_plano_id -> aluno_id).
CREATE TABLE IF NOT EXISTS pagamentos (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    mensalidade_id  INT UNSIGNED NOT NULL,
    valor_pago      DECIMAL(10,2) NOT NULL,
    data_pagamento  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    forma_pagamento VARCHAR(30) NOT NULL COMMENT 'Ex: dinheiro, cartao, pix',
    registrado_por  INT UNSIGNED NOT NULL,
    observacoes     TEXT NULL,

    KEY idx_pagamentos_mensalidade (mensalidade_id),

    CONSTRAINT fk_pagamentos_mensalidade
        FOREIGN KEY (mensalidade_id) REFERENCES mensalidades(id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_pagamentos_usuario
        FOREIGN KEY (registrado_por) REFERENCES usuarios(id)
        ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ============================================================
-- MODULO: TREINOS E HISTORICO DE TREINOS
-- ============================================================
-- Catalogo de exercicios reutilizavel entre treinos. Cada academia
-- mantem o seu proprio catalogo.
CREATE TABLE IF NOT EXISTS exercicios (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    academia_id     INT UNSIGNED NOT NULL,
    nome            VARCHAR(100) NOT NULL,
    grupo_muscular  VARCHAR(50) NULL,
    descricao       TEXT NULL,

    KEY idx_exercicios_academia (academia_id),

    CONSTRAINT fk_exercicios_academia
        FOREIGN KEY (academia_id) REFERENCES academias(id)
        ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Decisao: um treino novo NUNCA substitui o
-- anterior. Ao criar um treino para o aluno, a aplicacao deve marcar
-- o treino ativo anterior como 'encerrado' e inserir uma nova linha
-- aqui, preservando cada versao como um snapshot completo do historico.
CREATE TABLE IF NOT EXISTS treinos (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    aluno_id        INT UNSIGNED NOT NULL,
    instrutor_id    INT UNSIGNED NOT NULL,
    nome            VARCHAR(100) NOT NULL,
    objetivo        VARCHAR(150) NULL,
    status          ENUM('ativo', 'encerrado') NOT NULL DEFAULT 'ativo',
    observacoes     TEXT NULL,
    data_criacao    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

    KEY idx_treinos_aluno_status (aluno_id, status),

    CONSTRAINT fk_treinos_aluno
        FOREIGN KEY (aluno_id) REFERENCES alunos(id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_treinos_instrutor
        FOREIGN KEY (instrutor_id) REFERENCES usuarios(id)
        ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Exercicios que compoem um treino especifico, com series/repeticoes/
-- carga proprias daquela versao do treino.
CREATE TABLE IF NOT EXISTS treino_exercicios (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    treino_id       INT UNSIGNED NOT NULL,
    exercicio_id    INT UNSIGNED NOT NULL,
    series          INT UNSIGNED NOT NULL,
    repeticoes      VARCHAR(20) NOT NULL COMMENT 'Ex: 8-12',
    carga           VARCHAR(20) NULL,
    descanso        VARCHAR(20) NULL,
    ordem           INT UNSIGNED NOT NULL DEFAULT 0,
    observacoes     VARCHAR(255) NULL,

    KEY idx_treino_exercicios_treino (treino_id),
    KEY idx_treino_exercicios_exercicio (exercicio_id),

    CONSTRAINT fk_treino_exercicios_treino
        FOREIGN KEY (treino_id) REFERENCES treinos(id)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_treino_exercicios_exercicio
        FOREIGN KEY (exercicio_id) REFERENCES exercicios(id)
        ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ============================================================
-- MODULO: AVALIACOES FISICAS E EVOLUCAO
-- ============================================================
-- Decisao: cada avaliacao gera uma NOVA linha -
-- nunca substitui a anterior. O historico de evolucao e
-- obtido consultando estas linhas ordenadas por data_avaliacao.
CREATE TABLE IF NOT EXISTS avaliacoes_fisicas (
    id                  INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    aluno_id            INT UNSIGNED NOT NULL,
    avaliador_id        INT UNSIGNED NOT NULL,
    data_avaliacao      DATE NOT NULL,
    peso                DECIMAL(5,2) NOT NULL COMMENT 'kg',
    altura              DECIMAL(3,2) NOT NULL COMMENT 'metros',
    imc                 DECIMAL(4,2) NOT NULL COMMENT 'Calculado pela aplicacao (peso / altura^2) e mantido como snapshot historico',
    percentual_gordura  DECIMAL(4,2) NULL,
    observacoes         TEXT NULL,

    KEY idx_avaliacoes_aluno_data (aluno_id, data_avaliacao),

    CONSTRAINT fk_avaliacoes_aluno
        FOREIGN KEY (aluno_id) REFERENCES alunos(id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_avaliacoes_avaliador
        FOREIGN KEY (avaliador_id) REFERENCES usuarios(id)
        ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Medidas corporais da avaliacao, em tabela flexivel (tipo/valor) em
-- vez de colunas fixas, pois a lista de medidas e aberta - assim novos tipos
-- de medida nao exigem alterar a estrutura da tabela.
CREATE TABLE IF NOT EXISTS avaliacao_medidas (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    avaliacao_id    INT UNSIGNED NOT NULL,
    tipo_medida     VARCHAR(50) NOT NULL COMMENT 'Ex: cintura, quadril, braco, peito, coxa, panturrilha',
    valor_cm        DECIMAL(5,2) NOT NULL,

    KEY idx_avaliacao_medidas_avaliacao (avaliacao_id),

    CONSTRAINT fk_avaliacao_medidas_avaliacao
        FOREIGN KEY (avaliacao_id) REFERENCES avaliacoes_fisicas(id)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ============================================================
-- MODULO: FREQUENCIA
-- ============================================================
-- Registro manual de entrada (recepcao). Estrutura preparada para,
-- futuramente, uma origem automatizada (catraca/QR code) sem
-- necessidade de alterar o modelo - bastaria passar registrado_por
-- como NULL ou adicionar uma coluna de origem, se necessario.
CREATE TABLE IF NOT EXISTS frequencia (
    id                  INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    aluno_id            INT UNSIGNED NOT NULL,
    data_hora_entrada   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    registrado_por      INT UNSIGNED NULL COMMENT 'Usuario (recepcionista/admin) que registrou a entrada manualmente',
    observacoes         VARCHAR(255) NULL,

    KEY idx_frequencia_aluno_data (aluno_id, data_hora_entrada),

    CONSTRAINT fk_frequencia_aluno
        FOREIGN KEY (aluno_id) REFERENCES alunos(id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_frequencia_usuario
        FOREIGN KEY (registrado_por) REFERENCES usuarios(id)
        ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- MODULO: DASHBOARD E RELATORIOS
-- ============================================================
-- Nao possuem tabelas proprias. Sao consultas (agregacoes/JOINs)
-- sobre as tabelas acima (alunos, mensalidades, pagamentos,
-- frequencia, treinos, avaliacoes_fisicas), garantindo que os
-- indicadores sempre reflitam dados reais do banco.
