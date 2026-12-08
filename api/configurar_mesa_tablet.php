<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/conexao.php';
require_once __DIR__ . '/../includes/tablet_device.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') tabletResponder(['sucesso'=>false,'erro'=>'Método não permitido.'], 405);
$dados = json_decode(file_get_contents('php://input'), true);
if (!is_array($dados)) tabletResponder(['sucesso'=>false,'erro'=>'Envie os dados em formato JSON.'], 400);
$login = trim((string)($dados['login'] ?? ''));
$senha = (string)($dados['senha'] ?? '');
$acao = (string)($dados['acao'] ?? 'listar_mesas');

if ($login === '' || $senha === '' || strlen($login) > 60) {
    tabletResponder(['sucesso'=>false,'erro'=>'Informe o login e a senha do funcionário.'], 422);
}

try {
    $stmt = $pdo->prepare("SELECT id, senha FROM usuarios WHERE login=? AND ativo=1 AND funcao IN ('gerente','atendente') LIMIT 1");
    $stmt->execute([$login]);
    $usuario = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$usuario || !password_verify($senha, $usuario['senha'])) {
        tabletResponder(['sucesso'=>false,'erro'=>'Credenciais inválidas ou usuário sem permissão.'], 401);
    }

    if ($acao === 'listar_mesas') {
        $mesas = $pdo->query('SELECT id,numero FROM mesas WHERE ativa=1 ORDER BY numero')->fetchAll(PDO::FETCH_ASSOC);
        tabletResponder(['sucesso'=>true,'mesas'=>$mesas]);
    }

    if ($acao === 'desvincular') {
        tabletIniciarSessao();
        $tokenAtual = (string)($_COOKIE[TABLET_COOKIE] ?? '');
        if (preg_match('/^[a-f0-9]{64}$/', $tokenAtual)) {
            $pdo->prepare('DELETE FROM tablet_dispositivos WHERE token_hash=?')->execute([hash('sha256', $tokenAtual)]);
        }
        tabletLimparVinculoSessao();
        tabletResponder(['sucesso'=>true,'mensagem'=>'Tablet desvinculado.']);
    }

    if ($acao !== 'configurar') tabletResponder(['sucesso'=>false,'erro'=>'Ação inválida.'], 400);
    $mesaId = filter_var($dados['mesa_id'] ?? null, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
    if (!$mesaId) tabletResponder(['sucesso'=>false,'erro'=>'Selecione uma mesa válida.'], 422);
    $stmt = $pdo->prepare('SELECT id,numero,status FROM mesas WHERE id=? AND ativa=1');
    $stmt->execute([$mesaId]);
    $mesa = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$mesa) tabletResponder(['sucesso'=>false,'erro'=>'Mesa inexistente ou inativa.'], 404);

    tabletIniciarSessao();
    session_regenerate_id(true);
    $token = bin2hex(random_bytes(32));
    $expiraEm = (new DateTimeImmutable('now'))->modify('+' . TABLET_COOKIE_DIAS . ' days');
    $pdo->beginTransaction();
    $tokenAtual = (string)($_COOKIE[TABLET_COOKIE] ?? '');
    if (preg_match('/^[a-f0-9]{64}$/', $tokenAtual)) {
        $pdo->prepare('DELETE FROM tablet_dispositivos WHERE token_hash=?')->execute([hash('sha256', $tokenAtual)]);
    }
    $stmt = $pdo->prepare('INSERT INTO tablet_dispositivos (token_hash,mesa_id,expira_em) VALUES (?,?,?)');
    $stmt->execute([hash('sha256', $token), $mesa['id'], $expiraEm->format('Y-m-d H:i:s')]);
    $pdo->commit();
    setcookie(TABLET_COOKIE, $token, tabletCookieOpcoes($expiraEm->getTimestamp()));
    tabletAtualizarSessao($mesa);
    tabletResponder(['sucesso'=>true,'numero'=>(string)$mesa['numero']]);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('Falha na configuração de mesa do tablet: ' . $e->getMessage());
    tabletResponder(['sucesso'=>false,'erro'=>'Não foi possível atualizar o vínculo deste tablet.'], 500);
}
