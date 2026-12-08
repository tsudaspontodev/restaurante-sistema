<?php
declare(strict_types=1);

if (session_status() !== PHP_SESSION_ACTIVE) {
    ini_set('session.use_strict_mode', '1');
    session_set_cookie_params([
        'httponly' => true,
        'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'samesite' => 'Lax',
        'path' => '/',
    ]);
    session_start();
}

require_once __DIR__ . '/../config/conexao.php';

function verificarAutenticacao(): void
{
    global $pdo;
    $id = filter_var($_SESSION['usuario_id'] ?? null, FILTER_VALIDATE_INT);
    if (!$id) {
        if (authRequisicaoJson()) {
            http_response_code(401);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['sucesso' => false, 'erro' => 'Autenticação necessária.'], JSON_UNESCAPED_UNICODE);
            exit;
        }
        header('Location: ' . authUrl('login.php'));
        exit;
    }
    $stmt = $pdo->prepare('SELECT nome, login, funcao, ativo FROM usuarios WHERE id = ?');
    $stmt->execute([$id]);
    $usuario = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$usuario || (int)$usuario['ativo'] !== 1) {
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
        }
        session_destroy();
        if (authRequisicaoJson()) {
            http_response_code(401);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['sucesso' => false, 'erro' => 'Usuário inativo ou sessão encerrada.'], JSON_UNESCAPED_UNICODE);
            exit;
        }
        header('Location: ' . authUrl('login.php?erro=acesso'));
        exit;
    }
    $_SESSION['usuario_nome'] = $usuario['nome'];
    $_SESSION['usuario_login'] = $usuario['login'];
    $_SESSION['usuario_funcao'] = $usuario['funcao'];
}

function authRequisicaoJson(): bool
{
    $script = str_replace('\\', '/', (string)($_SERVER['SCRIPT_NAME'] ?? ''));
    return str_contains((string)($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json')
        || str_contains((string)($_SERVER['CONTENT_TYPE'] ?? ''), 'application/json')
        || (bool)preg_match('~/(?:api/[^/]+|api_[^/]+)\.php$~', $script);
}

function authUrl(string $destino): string
{
    $script = str_replace('\\', '/', (string)($_SERVER['SCRIPT_NAME'] ?? '/'));
    $diretorio = trim(dirname($script), '/.');
    $profundidade = $diretorio === '' ? 0 : count(explode('/', $diretorio));
    $base = $profundidade > 0 ? str_repeat('../', $profundidade) : '';
    return $base . ltrim($destino, '/');
}

function exigirPermissao(array $funcoesPermitidas): void
{
    verificarAutenticacao();
    if (in_array((string)($_SESSION['usuario_funcao'] ?? ''), $funcoesPermitidas, true)) return;
    $_SESSION['aviso_acesso'] = 'Seu perfil não tem permissão para acessar essa área.';
    $destino = match ($_SESSION['usuario_funcao'] ?? '') {
        'gerente' => 'caixa/dashboard.php',
        'caixa' => 'caixa/index.php',
        'atendente' => 'caixa/index.php',
        default => 'login.php',
    };
    if (authRequisicaoJson()) {
        http_response_code(403);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['sucesso' => false, 'erro' => $_SESSION['aviso_acesso']], JSON_UNESCAPED_UNICODE);
        exit;
    }
    header('Location: ' . authUrl($destino));
    exit;
}

function destinoPorFuncao(string $funcao): string
{
    return match ($funcao) {
        'gerente' => 'caixa/dashboard.php',
        'caixa' => 'caixa/index.php',
        'atendente' => 'caixa/index.php',
        default => 'login.php',
    };
}
