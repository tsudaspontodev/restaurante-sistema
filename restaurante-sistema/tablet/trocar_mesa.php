<?php
declare(strict_types=1);

if (session_status() !== PHP_SESSION_ACTIVE) session_start();
if (($_SESSION['autorizado_troca_mesa'] ?? false) !== true) {
    header('Location: index.php');
    exit;
}

require_once __DIR__ . '/../config/db.php';
$mesaAtual = trim((string)($_GET['mesa'] ?? ''));
$_SESSION['csrf_troca_mesa'] ??= bin2hex(random_bytes(32));
$csrf = (string)$_SESSION['csrf_troca_mesa'];
$erro = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($csrf, (string)($_POST['csrf_token'] ?? ''))) {
        http_response_code(403);
        $erro = 'Sessão expirada. Atualize a página e tente novamente.';
    } elseif (($_POST['acao'] ?? '') === 'cancelar') {
        unset($_SESSION['autorizado_troca_mesa'], $_SESSION['csrf_troca_mesa']);
        header('Location: index.php' . ($mesaAtual !== '' ? '?mesa=' . rawurlencode($mesaAtual) : ''));
        exit;
    } elseif (($_POST['acao'] ?? '') === 'selecionar') {
        $numeroMesa = trim((string)($_POST['mesa'] ?? ''));
        $stmt = $pdo->prepare('SELECT numero FROM mesas WHERE numero = ? AND ativa = 1 LIMIT 1');
        $stmt->execute([$numeroMesa]);
        $mesaSelecionada = $stmt->fetchColumn();
        if ($mesaSelecionada === false) {
            $erro = 'Selecione uma mesa ativa.';
        } else {
            unset($_SESSION['autorizado_troca_mesa'], $_SESSION['csrf_troca_mesa']);
            header('Location: index.php?mesa=' . rawurlencode((string)$mesaSelecionada));
            exit;
        }
    }
}

$mesas = $pdo->query('SELECT numero, status, ativa FROM mesas ORDER BY numero ASC')->fetchAll(PDO::FETCH_ASSOC);
$statusInfo = [
    'livre' => ['Livre', 'success'],
    'ocupada' => ['Ocupada', 'danger'],
    'fechamento' => ['Fechamento', 'warning'],
];
?>
<!doctype html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Alterar Numeração da Mesa</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        .mesa-opcao { min-height: 145px; cursor: pointer; transition: transform .15s, box-shadow .15s; }
        .mesa-opcao:hover { transform: translateY(-2px); }
        .btn-check:checked + .mesa-opcao { border-color: var(--bs-primary); box-shadow: 0 0 0 .2rem rgba(13,110,253,.2); background: #f0f6ff; }
        .mesa-opcao.inativa { cursor: not-allowed; opacity: .58; }
    </style>
</head>
<body class="bg-light">
<main class="container py-4 py-lg-5">
    <header class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3 mb-4">
        <div>
            <h1 class="h2 mb-1">Alterar Numeração da Mesa</h1>
            <p class="text-secondary mb-0">Mesa atual: <strong><?= $mesaAtual !== '' ? htmlspecialchars($mesaAtual, ENT_QUOTES, 'UTF-8') : 'não informada' ?></strong></p>
        </div>
        <form method="post" class="m-0">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
            <input type="hidden" name="acao" value="cancelar">
            <button class="btn btn-outline-secondary btn-lg" type="submit">Cancelar</button>
        </form>
    </header>

    <?php if ($erro): ?><div class="alert alert-danger" role="alert"><?= htmlspecialchars($erro, ENT_QUOTES, 'UTF-8') ?></div><?php endif; ?>
    <?php if (!$mesas): ?>
        <div class="alert alert-warning">Não há mesas cadastradas.</div>
    <?php else: ?>
        <form method="post" id="formEscolherMesa">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
            <input type="hidden" name="acao" value="selecionar">
            <div class="row g-3 g-lg-4">
                <?php foreach ($mesas as $indice => $mesa):
                    $numero = (string)$mesa['numero'];
                    $ativa = (int)$mesa['ativa'] === 1;
                    [$status, $cor] = $statusInfo[$mesa['status']] ?? ['Desconhecido', 'secondary'];
                    $id = 'mesa-' . $indice;
                    $atual = $mesaAtual !== '' && $numero === $mesaAtual;
                ?>
                    <div class="col-6 col-md-4 col-lg-3">
                        <input class="btn-check" type="radio" name="mesa" id="<?= $id ?>" value="<?= htmlspecialchars($numero, ENT_QUOTES, 'UTF-8') ?>" <?= !$ativa ? 'disabled' : '' ?> <?= $ativa && $atual ? 'checked' : '' ?> required>
                        <label class="card mesa-opcao <?= !$ativa ? 'inativa' : '' ?> <?= $atual ? 'border-primary border-3' : '' ?>" for="<?= $id ?>">
                            <span class="card-body d-flex flex-column justify-content-center align-items-center text-center gap-2">
                                <span class="fs-3 fw-bold">Mesa <?= htmlspecialchars($numero, ENT_QUOTES, 'UTF-8') ?></span>
                                <span class="badge text-bg-<?= $cor ?>"><?= htmlspecialchars($ativa ? $status : 'Inativa', ENT_QUOTES, 'UTF-8') ?></span>
                                <?php if ($atual): ?><span class="badge text-bg-primary">Mesa atual</span><?php endif; ?>
                            </span>
                        </label>
                    </div>
                <?php endforeach; ?>
            </div>
            <div class="d-flex justify-content-end mt-4">
                <button class="btn btn-primary btn-lg px-4" type="submit" <?= !array_filter($mesas, fn($mesa) => (int)$mesa['ativa'] === 1) ? 'disabled' : '' ?>>Confirmar Troca</button>
            </div>
        </form>
    <?php endif; ?>
</main>
</body>
</html>
