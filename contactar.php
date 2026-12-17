<?php
/*
 * Base Online — envio do formulário de contacto
 * Funciona em alojamento cPanel com PHP (função mail()).
 *
 * ANTES DE PUBLICAR, confirma as duas linhas abaixo:
 *  - DESTINO: o e-mail onde queres receber os contactos.
 *  - REMETENTE: tem de ser um e-mail do teu domínio (criado no cPanel),
 *    senão os e-mails podem ir parar ao spam ou nem chegar.
 */
const DESTINO   = 'diogo@baseonline.pt';
const REMETENTE = 'site@baseonline.pt';
const ASSUNTO   = 'Novo contacto pelo site Base Online';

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

$permitidos = ['Websites', 'Redes sociais', 'Google', 'E-mail marketing', 'Anúncios', 'Design', 'Ainda não sei'];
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
$nomeRemetente = '=?UTF-8?B?' . base64_encode('Site Base Online') . '?=';

$cabecalhos  = "From: $nomeRemetente <" . REMETENTE . ">\r\n";
$cabecalhos .= "Reply-To: $email\r\n";
$cabecalhos .= "MIME-Version: 1.0\r\n";
$cabecalhos .= "Content-Type: text/plain; charset=UTF-8\r\n";
$cabecalhos .= "Content-Transfer-Encoding: 8bit\r\n";

$enviado = mail(DESTINO, $assunto, $corpo, $cabecalhos, '-f' . REMETENTE);

if ($enviado) {
    $registos[] = time();
    @file_put_contents($ficheiro, implode(',', $registos), LOCK_EX);
    responder(true, 'Obrigado! Recebi a tua mensagem e respondo em breve.', $ajax);
}

responder(false, 'Não foi possível enviar agora. Tenta de novo ou fala comigo pelo WhatsApp.', $ajax);
