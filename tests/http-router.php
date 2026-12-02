<?php
// Exclusivo do servidor CLI de testes, vinculado a 127.0.0.1. Não publicar.
if (PHP_SAPI !== 'cli-server') { http_response_code(404); exit; }
require_once __DIR__.'/../includes/config.php';
putenv('PRE_ORC_EMAIL_MODO=teste');
return false;
