<?php

require_once __DIR__ . '/includes/auth.php';

iniciarSessao();

if (estaLogado()) {
    header('Location: /evfit/pages/home.php');
} else {
    header('Location: /evfit/pages/login.php');
}
exit;
