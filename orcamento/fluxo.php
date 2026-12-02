<?php

use PHPMailer\PHPMailer\Exception as MailException;
use PHPMailer\PHPMailer\PHPMailer;

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/catalogo.php';

const PRE_ORC_CONSENTIMENTO = 'Autorizo o uso dos meus dados exclusivamente para contato comercial e envio de orçamento pela Ksabox. Garantimos que suas informações não serão compartilhadas com terceiros.';
const PRE_ORC_CONSENTIMENTO_VERSAO = '1';
// Confirmação por e-mail reativada para a publicação em produção.
const PRE_ORC_VERIFICAR_EMAIL = true;
const PRE_ORC_COMO_CONHECEU = ['Indicação', 'Pesquisa no Google', 'Pesquisa no Bing', 'Instagram', 'Facebook', 'youtube', 'outros'];

final class PreOrcErro extends RuntimeException {}

function preOrcToken(): string
{
    return $_SESSION['pre_orc_token'] ??= bin2hex(random_bytes(32));
}

function preOrcVerificarToken(mixed $token): void
{
    if (!is_string($token) || !hash_equals(preOrcToken(), $token)) {
        throw new PreOrcErro('Sessão inválida. Recarregue a página e tente novamente.', 403);
    }
}

function preOrcModoTeste(): bool
{
    $host = parse_url(APP_URL, PHP_URL_HOST);
    return in_array($host, ['localhost', '127.0.0.1', '::1', '[::1]'], true)
        && preg_match('/\A(?:localhost|127\.0\.0\.1|\[::1\])(?::[0-9]+)?\z/i', $_SERVER['HTTP_HOST'] ?? '')
        && in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true)
        && (getenv('PRE_ORC_EMAIL_MODO') === 'teste' || is_file(__DIR__ . '/modo-teste.local.php'));
}

function preOrcEnviarEmail(string $email, string $assunto, string $texto, ?string $pdf = null, string $nomePdf = 'pre-orcamento.pdf'): void
{
    if (preOrcModoTeste()) {
        return;
    }

    $remetente = getenv('PRE_ORC_EMAIL_REMETENTE');
    if (!$remetente || !filter_var($remetente, FILTER_VALIDATE_EMAIL)) {
        throw new PreOrcErro('O envio de e-mail está indisponível no momento. Tente novamente mais tarde.', 503);
    }

    $host = getenv('PRE_ORC_SMTP_HOST');
    if ($host !== false) {
        preOrcEnviarSmtp($host, $remetente, $email, $assunto, $texto, $pdf, $nomePdf);
        return;
    }

    $headers = [
        'From' => 'Ksabox <' . $remetente . '>',
        'MIME-Version' => '1.0',
        'Content-Type' => 'text/plain; charset=UTF-8',
        'Content-Transfer-Encoding' => 'quoted-printable',
    ];
    $corpo = quoted_printable_encode($texto);
    if ($pdf !== null) {
        $limite = 'ksabox-' . bin2hex(random_bytes(16));
        $headers['Content-Type'] = 'multipart/mixed; boundary="' . $limite . '"';
        unset($headers['Content-Transfer-Encoding']);
        $corpo = "--$limite\r\nContent-Type: text/plain; charset=UTF-8\r\n"
            . "Content-Transfer-Encoding: quoted-printable\r\n\r\n$corpo\r\n"
            . "--$limite\r\nContent-Type: application/pdf\r\n"
            . "Content-Disposition: attachment; filename=\"$nomePdf\"\r\n"
            . "Content-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode($pdf))
            . "--$limite--\r\n";
    }

    $enviado = @mail($email, '=?UTF-8?B?' . base64_encode($assunto) . '?=', $corpo, $headers);
    if (!$enviado) {
        throw new PreOrcErro('Não foi possível enviar o e-mail. Tente novamente mais tarde.', 503);
    }
}

function preOrcEnviarSmtp(
    string $host, string $remetente, string $email, string $assunto, string $texto, ?string $pdf, string $nomePdf
): void {
    $autoload = __DIR__ . '/vendor/autoload.php';
    if (is_file($autoload)) {
        require_once $autoload;
    }
    if (!class_exists(PHPMailer::class)) {
        error_log('Pré-orçamento: PHPMailer ausente em orcamento/vendor.');
        throw new PreOrcErro('O envio de e-mail está indisponível no momento. Tente novamente mais tarde.', 503);
    }

    $usuario = getenv('PRE_ORC_SMTP_USUARIO');
    $senha = getenv('PRE_ORC_SMTP_SENHA');
    $porta = filter_var(getenv('PRE_ORC_SMTP_PORTA'), FILTER_VALIDATE_INT, [
        'options' => ['min_range' => 1, 'max_range' => 65535],
    ]);
    $seguranca = match (strtolower((string) getenv('PRE_ORC_SMTP_SEGURANCA'))) {
        'tls', 'starttls' => PHPMailer::ENCRYPTION_STARTTLS,
        'ssl', 'smtps' => PHPMailer::ENCRYPTION_SMTPS,
        default => null,
    };
    if (!filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME) || !$porta || !$seguranca
        || $usuario === false || $usuario === '' || $senha === false || $senha === '' || !extension_loaded('openssl')) {
        error_log('Pré-orçamento: revise as configurações PRE_ORC_SMTP_* e a extensão OpenSSL do PHP.');
        throw new PreOrcErro('O envio de e-mail está indisponível no momento. Tente novamente mais tarde.', 503);
    }

    try {
        $mail = new PHPMailer(true);
        $mail->isSMTP();
        $mail->Host = $host;
        $mail->Port = $porta;
        $mail->SMTPSecure = $seguranca;
        $mail->SMTPAuth = true;
        $mail->Username = $usuario;
        $mail->Password = $senha;
        $mail->Timeout = 10;
        $mail->CharSet = PHPMailer::CHARSET_UTF8;
        $mail->setFrom($remetente, 'Ksabox');
        $mail->addAddress($email);
        $mail->Subject = $assunto;
        $mail->Body = $texto;
        if ($pdf !== null) {
            $mail->addStringAttachment($pdf, $nomePdf, PHPMailer::ENCODING_BASE64, 'application/pdf');
        }
        $mail->send();
    } catch (MailException $e) {
        error_log('Pré-orçamento: falha no envio SMTP. ' . $e->getMessage());
        throw new PreOrcErro('Não foi possível enviar o e-mail. Tente novamente mais tarde.', 503, $e);
    }
}

function preOrcLimitar(PDO $pdo, string $tipo, string $valor, int $maximo, int $segundos): void
{
    $agora = time();
    $janela = intdiv($agora, $segundos);
    $chave = hash_hmac('sha256', "$tipo:$janela:$valor", APP_SECRET);
    $pdo->exec('DELETE FROM pre_orcamento_limites WHERE expira_em < UNIX_TIMESTAMP() LIMIT 100');
    $stmt = $pdo->prepare('INSERT INTO pre_orcamento_limites (chave, total, expira_em) VALUES (?, 1, ?)
        ON DUPLICATE KEY UPDATE total = total + 1');
    $stmt->execute([$chave, ($janela + 1) * $segundos]);
    $stmt = $pdo->prepare('SELECT total FROM pre_orcamento_limites WHERE chave = ?');
    $stmt->execute([$chave]);
    if ((int) $stmt->fetchColumn() > $maximo) {
        throw new PreOrcErro('Muitas tentativas em pouco tempo. Aguarde e tente novamente.', 429);
    }
}

function preOrcContato(array $dados): array
{
    $cidade = is_string($dados['cidade'] ?? null) ? trim($dados['cidade']) : '';
    $uf = is_string($dados['uf'] ?? null) ? trim($dados['uf']) : '';
    $como_conheceu = is_string($dados['como_conheceu'] ?? null) ? $dados['como_conheceu'] : '';
    if ($cidade === '' || !preg_match('/\A[^\p{C}]{1,100}\z/u', $cidade)) {
        throw new PreOrcErro('Informe sua cidade (até 100 caracteres).', 422);
    }
    if (!in_array($uf, PRE_ORC_UFS, true)) {
        throw new PreOrcErro('Selecione seu estado (UF).', 422);
    }
    if (!in_array($como_conheceu, PRE_ORC_COMO_CONHECEU, true)) {
        throw new PreOrcErro('Selecione como conheceu a Ksabox.', 422);
    }
    $nome = is_string($dados['nome'] ?? null) ? trim($dados['nome']) : '';
    $email = is_string($dados['email'] ?? null) ? strtolower(trim($dados['email'])) : '';
    $telefone = is_string($dados['telefone'] ?? null) ? trim($dados['telefone']) : '';
    if ($nome === '' || !preg_match('/\A[^\p{C}]{1,100}\z/u', $nome)) {
        throw new PreOrcErro('Informe seu nome.', 422);
    }
    if (strlen($email) > 254 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        throw new PreOrcErro('Informe um endereço de e-mail válido.', 422);
    }
    if (!preg_match('/\A\+?[0-9(). -]{8,30}\z/', $telefone)) {
        throw new PreOrcErro('Informe um telefone válido com DDD.', 422);
    }
    $digitos = preg_replace('/\D/', '', $telefone);
    if (strlen($digitos) < 10 || strlen($digitos) > 15) {
        throw new PreOrcErro('Informe um telefone válido com DDD.', 422);
    }
    if (($dados['consentimento'] ?? null) !== '1') {
        throw new PreOrcErro('Marque a autorização para continuar.', 422);
    }
    $telefone = (str_starts_with($telefone, '+') ? '+' : '') . $digitos;
    return compact('nome', 'email', 'telefone', 'cidade', 'uf', 'como_conheceu') + ['consentimento_em' => date('Y-m-d H:i:s')];
}

function preOrcOrigem(PDO $pdo, string $email): ?string
{
    $stmt = $pdo->prepare("SELECT origem FROM pre_orcamento_contatos WHERE email = ? AND origem <> 'cadastro' LIMIT 1");
    $stmt->execute([$email]);
    $origem = $stmt->fetchColumn();
    if ($origem !== false) {
        return $origem;
    }

    $stmt = $pdo->prepare('SELECT 1 FROM clientes WHERE ativo = 1 AND LOWER(TRIM(email)) = ? LIMIT 1');
    $stmt->execute([$email]);
    return $stmt->fetchColumn() ? 'clientes' : null;
}

function preOrcAutorizar(PDO $pdo, array $contato, string $origem): void
{
    // Também valida cadastros pendentes iniciados antes desta atualização.
    preOrcContato($contato + ['consentimento' => '1']);
    $stmt = $pdo->prepare('INSERT INTO pre_orcamento_contatos
        (email, nome, telefone, consentimento_em, consentimento_versao, origem, cidade, uf, como_conheceu)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE id = LAST_INSERT_ID(id),
        cidade = VALUES(cidade), uf = VALUES(uf), como_conheceu = VALUES(como_conheceu), origem = VALUES(origem)');
    $stmt->execute([$contato['email'], $contato['nome'], $contato['telefone'], $contato['consentimento_em'], PRE_ORC_CONSENTIMENTO_VERSAO, $origem,
        $contato['cidade'], $contato['uf'], $contato['como_conheceu']]);
    session_regenerate_id(true);
    unset($_SESSION['pre_orc_pendente'], $_SESSION['pre_orc_token']);
    $_SESSION['pre_orc_contato'] = $contato + [
        'id' => (int) $pdo->lastInsertId(),
        'sessao' => bin2hex(random_bytes(16)),
        'verificacao_email' => PRE_ORC_VERIFICAR_EMAIL,
        'expira' => time() + 7200,
    ];
}

function preOrcSolicitarCodigo(PDO $pdo, array $contato): void
{
    preOrcLimitar($pdo, 'codigo-ip', $_SERVER['REMOTE_ADDR'] ?? '', 20, 900);
    preOrcLimitar($pdo, 'codigo-email', $contato['email'], 4, 900);
    $codigo = preOrcModoTeste() ? '1234' : (string) random_int(100000, 999999);
    preOrcEnviarEmail($contato['email'], 'Seu código de acesso | Ksabox',
        "Olá, {$contato['nome']}.\n\nSeu código para acessar o pré-orçamento da Ksabox é $codigo.\nO código vale por 10 minutos.\n");
    $_SESSION['pre_orc_pendente'] = [
        'contato' => $contato, 'hash' => password_hash($codigo, PASSWORD_DEFAULT),
        'expira' => time() + 600, 'reenviar' => time() + 60, 'tentativas' => 0,
    ];
}

function preOrcConfirmar(PDO $pdo, mixed $codigo): void
{
    $pendente = $_SESSION['pre_orc_pendente'] ?? null;
    if (!$pendente || $pendente['expira'] <= time() || $pendente['tentativas'] >= 5) {
        throw new PreOrcErro('Solicite um novo código para continuar.', 422);
    }
    $_SESSION['pre_orc_pendente']['tentativas']++;
    if (!is_string($codigo) || !preg_match('/\A[0-9]{4,6}\z/', trim($codigo)) || !password_verify(trim($codigo), $pendente['hash'])) {
        throw new PreOrcErro('Código incorreto. Confira os números e tente novamente.', 422);
    }
    preOrcAutorizar($pdo, $pendente['contato'], 'codigo');
}

function preOrcAutorizado(): ?array
{
    $contato = $_SESSION['pre_orc_contato'] ?? null;
    if (!$contato || $contato['expira'] <= time() || (PRE_ORC_VERIFICAR_EMAIL && empty($contato['verificacao_email']))) {
        unset($_SESSION['pre_orc_contato']);
        return null;
    }
    return $contato;
}
