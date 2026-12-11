<?php
declare(strict_types=1);

require_once __DIR__ . '/../../config/db.php';

if (session_status() !== PHP_SESSION_ACTIVE) session_start();

header('Content-Type: application/json; charset=utf-8');

function responder(int $status, array $dados): never
{
    http_response_code($status);
    echo json_encode($dados, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    responder(405, ['sucesso' => false, 'mensagem' => 'Método não permitido.']);
}

$tipoConteudo = strtolower(trim(explode(';', $_SERVER['CONTENT_TYPE'] ?? '')[0]));
if ($tipoConteudo === 'application/json') {
    $entrada = json_decode((string)file_get_contents('php://input'), true);
    $entrada = is_array($entrada) ? $entrada : [];
} else {
    $entrada = $_POST;
}

$usuario = trim((string)($entrada['usuario'] ?? ''));
$senha = (string)($entrada['senha'] ?? '');
if ($usuario === '' || $senha === '' || strlen($usuario) > 60) {
    responder(401, ['sucesso' => false, 'mensagem' => 'Usuário ou senha inválidos.']);
}

$stmt = $pdo->prepare("SELECT senha FROM usuarios WHERE login = ? AND ativo = 1 AND funcao IN ('gerente', 'caixa', 'atendente') LIMIT 1");
$stmt->execute([$usuario]);
$registro = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$registro || !password_verify($senha, (string)$registro['senha'])) {
    responder(401, ['sucesso' => false, 'mensagem' => 'Usuário ou senha inválidos.']);
}

session_regenerate_id(true);
$_SESSION['autorizado_troca_mesa'] = true;
responder(200, ['sucesso' => true]);
