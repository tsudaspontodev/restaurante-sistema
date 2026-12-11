<?php
require_once __DIR__ . '/auth.php';
verificarAutenticacao();
$funcaoAtual = (string)$_SESSION['usuario_funcao'];
$pastaCaixa = str_contains(str_replace('\\', '/', (string)($_SERVER['SCRIPT_NAME'] ?? '')), '/caixa/') ? '' : 'caixa/';
?>
<nav class="navbar navbar-dark bg-dark shadow-sm"><div class="container-fluid"><a class="navbar-brand fw-bold" href="<?= $funcaoAtual === 'gerente' ? $pastaCaixa . 'dashboard.php' : $pastaCaixa . 'index.php' ?>">Restaurante · <?= htmlspecialchars(ucfirst($funcaoAtual), ENT_QUOTES, 'UTF-8') ?></a><div class="d-flex flex-wrap gap-2 align-items-center"><span class="navbar-text text-white"><?= htmlspecialchars((string)$_SESSION['usuario_nome'], ENT_QUOTES, 'UTF-8') ?></span><?php if ($funcaoAtual === 'gerente'): ?><a class="btn btn-sm btn-outline-light" href="<?= $pastaCaixa ?>index.php">Pedidos / Caixa</a><a class="btn btn-sm btn-outline-light" href="<?= $pastaCaixa ?>produtos.php">Produtos</a><a class="btn btn-sm btn-outline-light" href="<?= $pastaCaixa ?>clientes.php">Clientes</a><a class="btn btn-sm btn-outline-light" href="<?= $pastaCaixa ?>usuarios.php">Usuários</a><?php endif; ?><a class="btn btn-sm btn-outline-warning" href="<?= $pastaCaixa ?>index.php">Operação</a><a class="btn btn-sm btn-danger" href="<?= $pastaCaixa ?>../logout.php">Sair</a></div></div></nav>
