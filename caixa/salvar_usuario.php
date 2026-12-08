<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth.php';
exigirPermissao(['gerente']);
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !hash_equals((string)($_SESSION['csrf_token'] ?? ''), (string)($_POST['csrf_token'] ?? ''))) {
    http_response_code(400);
    exit('Requisição inválida. Atualize a página e tente novamente.');
}
$id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: null;
$nome = trim((string)($_POST['nome'] ?? ''));
$login = trim((string)($_POST['login'] ?? ''));
$senha = (string)($_POST['senha'] ?? '');
$funcao = (string)($_POST['funcao'] ?? '');
$ativo = isset($_POST['ativo']) ? 1 : 0;
$erro = '';
try {
    if ($nome === '' || mb_strlen($nome) > 100) throw new InvalidArgumentException('Informe um nome com até 100 caracteres.');
    if ($login === '' || mb_strlen($login) > 60) throw new InvalidArgumentException('Informe um login com até 60 caracteres.');
    if (!in_array($funcao, ['gerente', 'caixa', 'atendente'], true)) throw new InvalidArgumentException('Selecione uma função válida.');
    if (!$id && strlen($senha) < 8) throw new InvalidArgumentException('A senha deve ter ao menos 8 caracteres.');
    if ($senha !== '' && strlen($senha) < 8) throw new InvalidArgumentException('A senha deve ter ao menos 8 caracteres.');

    $pdo->beginTransaction();
    $stmt = $pdo->prepare('SELECT id,nome,login,funcao,ativo FROM usuarios WHERE id = ? FOR UPDATE');
    if ($id) { $stmt->execute([$id]); $atual = $stmt->fetch(PDO::FETCH_ASSOC); if (!$atual) throw new InvalidArgumentException('Usuário não encontrado.'); }
    if ($id && (int)$atual['ativo'] === 1 && $atual['funcao'] === 'gerente' && ($funcao !== 'gerente' || $ativo !== 1)) {
        $q = $pdo->query("SELECT id FROM usuarios WHERE funcao='gerente' AND ativo=1 FOR UPDATE");
        if (count($q->fetchAll(PDO::FETCH_COLUMN)) <= 1) throw new RuntimeException('Não é possível rebaixar ou inativar o último gerente ativo.');
    }
    $check = $pdo->prepare('SELECT id FROM usuarios WHERE login=? AND id<>COALESCE(?,0)');
    $check->execute([$login, $id]);
    if ($check->fetchColumn()) throw new InvalidArgumentException('Este login já está em uso.');
    if ($id) {
        $sql = 'UPDATE usuarios SET nome=?, login=?, funcao=?, ativo=?'; $args = [$nome,$login,$funcao,$ativo];
        if ($senha !== '') { $sql .= ', senha=?'; $args[] = password_hash($senha, PASSWORD_DEFAULT); }
        $sql .= ' WHERE id=?'; $args[] = $id; $pdo->prepare($sql)->execute($args);
    } else {
        $pdo->prepare('INSERT INTO usuarios (nome,login,senha,funcao,ativo) VALUES (?,?,?,?,?)')->execute([$nome,$login,password_hash($senha,PASSWORD_DEFAULT),$funcao,$ativo]);
    }
    $pdo->commit();
    $_SESSION['flash_usuario'] = 'Usuário salvo com sucesso.';
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    $_SESSION['flash_usuario_erro'] = $e instanceof PDOException && ($e->errorInfo[1] ?? null) === 1062 ? 'Este login já está em uso.' : $e->getMessage();
}
header('Location: usuarios.php');
exit;
