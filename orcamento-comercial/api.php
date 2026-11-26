<?php

require_once __DIR__ . '/../includes/auth.php';
header('Cache-Control: no-store');
$usuarioComercial = requireComercial(true);
require __DIR__ . '/../orcamento/api.php';
