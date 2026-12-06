<?php

// Conexao centralizada com o banco MySQL (evfit).
// Todas as funcionalidades do sistema devem reutilizar getConexao()
// em vez de abrir conexoes proprias.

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
        } catch (PDOException $e) {
            error_log('Erro de conexao com o banco evfit: ' . $e->getMessage());
            http_response_code(500);
            die('Erro ao conectar ao banco de dados. Tente novamente mais tarde.');
        }
    }

    return $pdo;
}
