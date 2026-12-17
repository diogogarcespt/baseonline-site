<?php
/*
 * Base Online — envio do formulário de contacto
 * Funciona em alojamento cPanel com PHP. Envia por SMTP (a função mail() está desligada na webhs).
 *
 * ANTES DE PUBLICAR, confirma as duas linhas abaixo:
 *  - DESTINO: o e-mail onde queres receber os contactos.
 *  - REMETENTE: tem de ser um e-mail do teu domínio (criado no cPanel),
 *    senão os e-mails podem ir parar ao spam ou nem chegar.
 */
const DESTINO   = 'diogo@baseonline.pt';
const REMETENTE = 'site@baseonline.pt';
const ASSUNTO   = 'Novo contacto pelo site Base Online';

/*
 * O envio é feito por SMTP, com a conta site@baseonline.pt.
 * A palavra-passe NÃO fica aqui (o repositório é público): fica num ficheiro
 * fora da pasta do site, criado à mão no cPanel:
 *   /home/diogogar/config/smtp.php
 */
const CONFIG_SMTP = '/home/diogogar/config/smtp.php';

/* Limites de proteção contra spam */
const TEMPO_MINIMO   = 3;   // segundos mínimos para preencher o formulário
const MAX_POR_HORA   = 5;   // envios por endereço IP por hora
const MAX_LINKS      = 3;   // mensagens com mais links são recusadas

header('X-Content-Type-Options: nosniff');

$ajax = (isset($_SERVER['HTTP_ACCEPT']) && strpos($_SERVER['HTTP_ACCEPT'], 'application/json') !== false);

function responder($ok, $mensagem, $ajax) {
    if ($ajax) {
        header('Content-Type: application/json; charset=utf-8');
        http_response_code($ok ? 200 : 400);
        echo json_encode(['ok' => $ok, 'mensagem' => $mensagem], JSON_UNESCAPED_UNICODE);
    } else {
        header('Location: contactos.html?' . ($ok ? 'enviado=1' : 'erro=1') . '#form-contacto', true, 303);
    }
    exit;
}

/* Só aceita envios do formulário */
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Location: contactos.html', true, 303);
    exit;
}

/* 1. Campo escondido: se vier preenchido, é um robô. Fingimos sucesso. */
if (!empty($_POST['website'])) {
    responder(true, 'Mensagem enviada.', $ajax);
}

/* 2. Tempo de preenchimento: robôs enviam em menos de um segundo */
$t = isset($_POST['t']) ? (int) $_POST['t'] : 0;
if ($t > 0 && (time() - (int) floor($t / 1000)) < TEMPO_MINIMO) {
    responder(true, 'Mensagem enviada.', $ajax);
}

/* 3. Limite de envios por IP */
$ip = $_SERVER['REMOTE_ADDR'] ?? 'desconhecido';
$ficheiro = sys_get_temp_dir() . '/bo_form_' . md5($ip);
$registos = [];
if (is_file($ficheiro)) {
    $registos = array_filter(
        array_map('intval', explode(',', (string) file_get_contents($ficheiro))),
        function ($x) { return $x > time() - 3600; }
    );
}
if (count($registos) >= MAX_POR_HORA) {
    responder(false, 'Já enviaste várias mensagens. Tenta mais tarde ou fala comigo pelo WhatsApp.', $ajax);
}

/* 4. Ler e validar os campos */
function limpar($valor, $max) {
    $valor = trim((string) $valor);
    $valor = str_replace(["\r", "\n", "%0a", "%0d"], ' ', $valor); // impede injeção nos cabeçalhos
    return mb_substr(strip_tags($valor), 0, $max);
}

$nome     = limpar($_POST['nome'] ?? '', 100);
$empresa  = limpar($_POST['empresa'] ?? '', 120);
$email    = limpar($_POST['email'] ?? '', 150);
$telefone = limpar($_POST['telefone'] ?? '', 30);
$mensagem = mb_substr(trim(strip_tags((string) ($_POST['mensagem'] ?? ''))), 0, 3000);
$consent  = ($_POST['consentimento'] ?? '') === 'sim';

$permitidos = ['Websites', 'Redes sociais', 'Google', 'E-mail marketing', 'Anúncios', 'Design', 'Formação e consultoria', 'Ainda não sei'];
$servicos = [];
if (!empty($_POST['servicos']) && is_array($_POST['servicos'])) {
    foreach ($_POST['servicos'] as $s) {
        if (in_array($s, $permitidos, true)) { $servicos[] = $s; }
    }
}

if ($nome === '' || $mensagem === '' || !$consent || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    responder(false, 'Falta preencher algum campo obrigatório.', $ajax);
}

/* 5. Demasiados links costuma ser spam */
if (preg_match_all('#https?://|www\.#i', $mensagem) > MAX_LINKS) {
    responder(false, 'A mensagem tem demasiados links. Retira alguns e tenta de novo.', $ajax);
}

/* 6. Montar e enviar o e-mail */
$corpo  = "Novo contacto pelo site\n";
$corpo .= "------------------------\n\n";
$corpo .= "Nome: $nome\n";
$corpo .= "Empresa: " . ($empresa !== '' ? $empresa : '-') . "\n";
$corpo .= "E-mail: $email\n";
$corpo .= "Telefone: " . ($telefone !== '' ? $telefone : '-') . "\n";
$corpo .= "Serviços: " . ($servicos ? implode(', ', $servicos) : '-') . "\n\n";
$corpo .= "Mensagem:\n$mensagem\n\n";
$corpo .= "------------------------\n";
$corpo .= "Enviado a " . date('d/m/Y H:i') . " | Consentimento RGPD: sim\n";

$assunto = '=?UTF-8?B?' . base64_encode(ASSUNTO . ($empresa !== '' ? " | $empresa" : " | $nome")) . '?=';

$enviado = enviar_smtp(DESTINO, $assunto, $corpo, $email);

if ($enviado) {
    $registos[] = time();
    @file_put_contents($ficheiro, implode(',', $registos), LOCK_EX);
    responder(true, 'Obrigado! Recebi a tua mensagem e respondo em breve.', $ajax);
}

responder(false, 'Não foi possível enviar agora. Tenta de novo ou fala comigo pelo WhatsApp.', $ajax);


/* ---------- Envio por SMTP (sem bibliotecas externas) ---------- */
function smtp_ler($fp) {
    $resposta = '';
    while (($linha = fgets($fp, 515)) !== false) {
        $resposta .= $linha;
        if (strlen($linha) < 4 || $linha[3] === ' ') { break; }
    }
    return $resposta;
}

function smtp_cmd($fp, $comando, $esperado) {
    if ($comando !== null) { fwrite($fp, $comando . "\r\n"); }
    $resposta = smtp_ler($fp);
    if ((int) substr($resposta, 0, 3) !== $esperado) {
        throw new Exception('SMTP: esperado ' . $esperado . ', recebido: ' . trim($resposta));
    }
    return $resposta;
}

function enviar_smtp($para, $assunto, $corpo, $responderPara) {
    if (!is_file(CONFIG_SMTP)) {
        error_log('Formulário: falta o ficheiro ' . CONFIG_SMTP);
        return false;
    }
    $cfg = require CONFIG_SMTP; // devolve ['host','port','user','pass']
    $host = $cfg['host'] ?? 'ssl://mail.baseonline.pt';
    $port = (int) ($cfg['port'] ?? 465);

    $ctx = stream_context_create(['ssl' => ['verify_peer' => true, 'verify_peer_name' => true]]);
    $fp = @stream_socket_client($host . ':' . $port, $errno, $errstr, 15, STREAM_CLIENT_CONNECT, $ctx);
    if (!$fp) {
        error_log("Formulário: ligação SMTP falhou ($errno) $errstr");
        return false;
    }
    stream_set_timeout($fp, 15);

    try {
        smtp_cmd($fp, null, 220);
        smtp_cmd($fp, 'EHLO baseonline.pt', 250);
        smtp_cmd($fp, 'AUTH LOGIN', 334);
        smtp_cmd($fp, base64_encode($cfg['user']), 334);
        smtp_cmd($fp, base64_encode($cfg['pass']), 235);
        smtp_cmd($fp, 'MAIL FROM:<' . REMETENTE . '>', 250);
        smtp_cmd($fp, 'RCPT TO:<' . $para . '>', 250);
        smtp_cmd($fp, 'DATA', 354);

        $nomeRemetente = '=?UTF-8?B?' . base64_encode('Site Base Online') . '?=';
        $cab  = 'Date: ' . date('r') . "\r\n";
        $cab .= "From: $nomeRemetente <" . REMETENTE . ">\r\n";
        $cab .= "To: <$para>\r\n";
        $cab .= "Reply-To: <$responderPara>\r\n";
        $cab .= "Subject: $assunto\r\n";
        $cab .= 'Message-ID: <' . bin2hex(random_bytes(12)) . '@baseonline.pt>' . "\r\n";
        $cab .= "MIME-Version: 1.0\r\n";
        $cab .= "Content-Type: text/plain; charset=UTF-8\r\n";
        $cab .= "Content-Transfer-Encoding: base64\r\n";

        $texto = chunk_split(base64_encode(str_replace("\n", "\r\n", str_replace("\r\n", "\n", $corpo))), 76, "\r\n");
        fwrite($fp, $cab . "\r\n" . $texto . "\r\n.\r\n");
        smtp_cmd($fp, null, 250);
        fwrite($fp, "QUIT\r\n");
        fclose($fp);
        return true;
    } catch (Exception $e) {
        error_log('Formulário: ' . $e->getMessage());
        @fclose($fp);
        return false;
    }
}

