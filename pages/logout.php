<?php

require_once __DIR__ . '/../includes/auth.php';

encerrarSessao();

header('Location: /evfit/pages/login.php');
exit;
