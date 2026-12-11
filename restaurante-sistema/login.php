<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/auth.php';
if (!empty($_SESSION['usuario_id'])) {
    header('Location: ' . (($_SESSION['usuario_funcao'] ?? '') === 'gerente' ? 'caixa/dashboard.php' : 'caixa/index.php'));
    exit;
}
$erro = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $login = trim((string)($_POST['login'] ?? ''));
    $senha = (string)($_POST['senha'] ?? '');
    $stmt = $pdo->prepare('SELECT id,nome,login,senha,funcao,ativo FROM usuarios WHERE login = ? LIMIT 1');
    $stmt->execute([$login]);
    $usuario = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($usuario && (int)$usuario['ativo'] === 1 && password_verify($senha, $usuario['senha'])) {
        session_regenerate_id(true);
        $_SESSION['usuario_id'] = (int)$usuario['id'];
        $_SESSION['usuario_nome'] = $usuario['nome'];
        $_SESSION['usuario_login'] = $usuario['login'];
        $_SESSION['usuario_funcao'] = $usuario['funcao'];
        if (password_needs_rehash($usuario['senha'], PASSWORD_DEFAULT)) {
            $hash = password_hash($senha, PASSWORD_DEFAULT);
            $pdo->prepare('UPDATE usuarios SET senha=? WHERE id=?')->execute([$hash, $usuario['id']]);
        }
        header('Location: ' . destinoPorFuncao($usuario['funcao']));
        exit;
    }
    $erro = 'Login ou senha inválidos, ou usuário inativo.';
}
if (isset($_GET['erro']) && $_GET['erro'] === 'acesso') $erro = 'Usuário inativo ou sessão encerrada. Fale com um gerente.';
if (session_status() === PHP_SESSION_ACTIVE && !empty($_SESSION['aviso_acesso'])) { $erro = (string)$_SESSION['aviso_acesso']; unset($_SESSION['aviso_acesso']); }
?>
<!doctype html><html lang="pt-BR"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Entrar · Sistema Restaurante</title><link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet"></head><body class="bg-light"><main class="container min-vh-100 d-flex align-items-center justify-content-center"><div class="card shadow-sm" style="width:min(100%,420px)"><div class="card-body p-4"><h1 class="h3 mb-1">Acesso ao sistema</h1><p class="text-secondary mb-4">Entre com suas credenciais de operador.</p><?php if ($erro): ?><div class="alert alert-danger" role="alert"><?= htmlspecialchars($erro, ENT_QUOTES, 'UTF-8') ?></div><?php endif; ?><form method="post" autocomplete="on"><div class="mb-3"><label class="form-label" for="login">Login</label><input class="form-control" id="login" name="login" maxlength="60" required autocomplete="username" autofocus></div><div class="mb-4"><label class="form-label" for="senha">Senha</label><input class="form-control" type="password" id="senha" name="senha" required autocomplete="current-password"></div><button class="btn btn-primary w-100">Entrar</button></form></div></div></main></body></html>
