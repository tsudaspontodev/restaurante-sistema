<?php
// tablet/index.php — Cardápio digital da mesa (Home)
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/tablet_mesa.php';
$mesaParametro = $_GET['mesa'] ?? null;
$mesa = tabletBuscarMesa($pdo, $mesaParametro);
$mesaInvalida = array_key_exists('mesa', $_GET) && $mesa === null;
$statusMesa = $mesa['status'] ?? null;
$mesasAtivas = $pdo->query('SELECT numero FROM mesas WHERE ativa=1 ORDER BY numero')->fetchAll(PDO::FETCH_COLUMN);

$produtos = $mesa ? $pdo->query("
    SELECT p.id, p.id_categoria, p.nome, p.descricao, p.preco, p.imagem_url,
           COALESCE(v.vendidos, 0) AS vendidos
    FROM produtos p
    JOIN categorias c ON c.id = p.id_categoria
    LEFT JOIN (SELECT id_produto, SUM(quantidade) AS vendidos FROM itens_pedido GROUP BY id_produto) v
           ON v.id_produto = p.id
    WHERE p.ativo = 1
    ORDER BY c.ordem ASC, p.nome ASC
")->fetchAll() : [];

$categorias = $mesa ? $pdo->query("
    SELECT c.id, c.nome
    FROM categorias c
    WHERE EXISTS (SELECT 1 FROM produtos p WHERE p.id_categoria = c.id AND p.ativo = 1)
    ORDER BY c.ordem ASC, c.nome ASC
")->fetchAll() : [];

$temFoto = fn(?string $url): bool => $url && preg_match('#^https?://#i', $url) && stripos($url, 'placehold.co') === false;

// Miniatura e descrição de cada categoria vêm dos seus produtos
foreach ($categorias as &$cat) {
    $itens = array_values(array_filter($produtos, fn($p) => $p['id_categoria'] == $cat['id']));
    usort($itens, fn($a, $b) => $b['vendidos'] <=> $a['vendidos']);
    $comFoto = array_values(array_filter($itens, fn($p) => $temFoto($p['imagem_url'])));
    $cat['imagem_url'] = $comFoto[0]['imagem_url'] ?? null;
    $cat['qtd'] = count($itens);
    $cat['preco_min'] = min(array_column($itens, 'preco'));
    $nomes = array_slice(array_column($itens, 'nome'), 0, 2);
    $cat['descricao'] = implode(', ', $nomes) . ($cat['qtd'] > 2 ? ' e mais' : '');
}
unset($cat);

// Destaques da casa: mais vendidos (com foto primeiro)
$destaques = $produtos;
usort($destaques, fn($a, $b) => [$temFoto($b['imagem_url']), $b['vendidos']] <=> [$temFoto($a['imagem_url']), $a['vendidos']]);
$destaques = array_column(array_slice($destaques, 0, 8), 'id');

$jsonFlags = JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;
?>
<!DOCTYPE html>
<html lang="pt-BR">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, user-scalable=no">
    <title>Cardápio Digital<?= $mesa ? ' — Mesa ' . htmlspecialchars((string)$mesa['numero'], ENT_QUOTES, 'UTF-8') : '' ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="../assets/css/tablet.css">
</head>

<body class="tablet">
    <?php if (!$mesa): ?>
    <main class="container min-vh-100 d-flex align-items-center justify-content-center py-4">
        <section class="card shadow border-0 text-center" style="max-width:520px;width:100%">
            <div class="card-body p-4 p-md-5">
                <div class="display-4 text-primary mb-3"><i class="bi bi-table"></i></div>
                <h1 class="h3">Selecione sua mesa</h1>
                <p class="text-secondary">Escolha o número da mesa para abrir o cardápio digital.</p>
                <?php if ($mesaInvalida): ?><div class="alert alert-danger" role="alert">Mesa inexistente ou inativa. Selecione uma mesa válida.</div><?php endif; ?>
                <?php if (!$mesasAtivas): ?><div class="alert alert-warning" role="alert">Não há mesas ativas cadastradas.</div>
                <?php else: ?>
                <form method="get" action="index.php" class="text-start">
                    <label class="form-label" for="mesaInicial">Número da mesa</label>
                    <select class="form-select form-select-lg" name="mesa" id="mesaInicial" required>
                        <option value="">Selecione...</option>
                        <?php foreach ($mesasAtivas as $numeroMesa): ?>
                            <option value="<?= htmlspecialchars((string)$numeroMesa, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars((string)$numeroMesa, ENT_QUOTES, 'UTF-8') ?></option>
                        <?php endforeach; ?>
                    </select>
                    <button class="btn btn-primary btn-lg w-100 mt-3" type="submit">Abrir cardápio</button>
                </form>
                <?php endif; ?>
            </div>
        </section>
    </main>
    <?php else: ?>
    <div class="tb-app">
        <!-- Menu lateral: categorias -->
        <aside class="tb-sidebar">
            <div class="tb-marca">
                <div class="tb-marca-icone"><i class="bi bi-fire"></i></div>
                <div>
                    <div class="tb-marca-nome">Cardápio Digital</div>
                    <div class="tb-marca-sub">Restaurante &amp; Lanchonete</div>
                </div>
            </div>

            <nav class="tb-categorias" id="listaCategorias" aria-label="Categorias do cardápio"></nav>
        </aside>

        <!-- Conteúdo principal -->
        <main class="tb-main">
            <header class="tb-topo">
                <div>
                    <p class="tb-saudacao mb-1">Olá! O que vai ser hoje?</p>
                    <h1 class="tb-titulo mb-0" id="tituloSecao">Destaques da Casa</h1>
                    <p class="tb-subtitulo mb-0" id="subtituloSecao">Os pratos mais pedidos pelos nossos clientes</p>
                </div>
                <div class="d-flex flex-wrap align-items-center gap-2">
                    <div class="tb-mesa"><i class="bi bi-geo-alt-fill"></i> Você está na Mesa <?= htmlspecialchars((string)$mesa['numero'], ENT_QUOTES, 'UTF-8') ?></div>
                    <button type="button" class="btn btn-outline-dark" data-bs-toggle="modal" data-bs-target="#modalTrocarMesa">Trocar mesa</button>
                    <button type="button" class="btn btn-dark" id="btnComanda" data-bs-toggle="offcanvas" data-bs-target="#painelComanda">
                        <i class="bi bi-receipt me-1"></i> Minha Comanda <strong id="comandaTotalTopo">R$ 0,00</strong>
                    </button>
                </div>
            </header>

            <section class="carousel slide tb-destaques d-none" id="carrosselDestaques" aria-label="Destaques da Casa">
                <div class="carousel-inner" id="slidesDestaques"></div>
                <div class="carousel-indicators" id="indicadoresDestaques"></div>
                <button class="carousel-control-prev" type="button" data-bs-target="#carrosselDestaques" data-bs-slide="prev" aria-label="Produto anterior">
                    <span class="carousel-control-prev-icon" aria-hidden="true"></span>
                </button>
                <button class="carousel-control-next" type="button" data-bs-target="#carrosselDestaques" data-bs-slide="next" aria-label="Próximo produto">
                    <span class="carousel-control-next-icon" aria-hidden="true"></span>
                </button>
            </section>
            <section class="tb-grid" id="gridProdutos" aria-live="polite"></section>
        </main>
    </div>

    <?php if ($mesa): ?>
    <div class="offcanvas offcanvas-end" tabindex="-1" id="painelComanda" aria-labelledby="painelComandaTitulo">
        <div class="offcanvas-header"><h5 class="offcanvas-title fw-bold" id="painelComandaTitulo">Minha Comanda</h5><button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="Fechar"></button></div>
        <div class="offcanvas-body" id="comandaCorpo"><p class="text-muted">Carregando comanda...</p></div>
        <div class="border-top p-3 bg-white">
            <div class="d-flex justify-content-between align-items-center mb-3"><span class="fw-semibold">Valor Total Consumido</span><strong class="fs-4" id="comandaTotalRodape">R$ 0,00</strong></div>
            <button type="button" class="btn btn-warning w-100 fw-bold" id="btnPedirConta"><i class="bi bi-bell-fill me-1"></i> Fechar a Conta</button>
            <div class="small text-warning-emphasis mt-2 d-none" id="avisoFechamento">O caixa foi avisado. Aguarde o atendimento.</div>
        </div>
    </div>
    <?php endif; ?>

    <!-- Barra do pedido -->
    <button type="button" class="tb-carrinho d-none" id="btnCarrinho" data-bs-toggle="offcanvas" data-bs-target="#painelPedido">
        <span class="tb-carrinho-qtd" id="carrinhoQtd">0</span>
        <span class="tb-carrinho-texto">Ver meu pedido</span>
        <span class="tb-carrinho-total" id="carrinhoTotal">R$ 0,00</span>
    </button>

    <!-- Painel do pedido -->
    <div class="offcanvas offcanvas-end tb-painel" tabindex="-1" id="painelPedido" aria-labelledby="painelPedidoTitulo">
        <div class="offcanvas-header">
            <h5 class="offcanvas-title fw-bold" id="painelPedidoTitulo"><i class="bi bi-bag-heart-fill me-2"></i>Meu pedido</h5>
            <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="Fechar"></button>
        </div>
        <div class="offcanvas-body" id="painelItens"></div>
        <div class="tb-painel-rodape">
            <div class="d-flex justify-content-between align-items-center">
                <span class="fw-semibold">Total</span>
                <span class="tb-painel-total" id="painelTotal">R$ 0,00</span>
            </div>
            <button type="button" class="btn btn-primary w-100 mt-3" id="btnEnviarPedido" <?= !$mesa || $statusMesa === 'fechamento' ? 'disabled' : '' ?>>Enviar pedido à cozinha</button>
        </div>
    </div>

    <!-- Personalização do item antes de adicioná-lo ao pedido -->
    <div class="modal fade" id="modalSelecionarItem" tabindex="-1" aria-labelledby="modalSelecionarItemTitulo" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <form class="modal-content" id="formSelecionarItem">
                <div class="modal-header">
                    <div>
                        <h2 class="modal-title fs-5 fw-bold" id="modalSelecionarItemTitulo">Personalizar item</h2>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
                </div>
                <div class="modal-body">
                    <div class="tb-item-selecionado">
                        <div class="tb-item-selecionado-foto" id="fotoSelecionarItem"><i class="bi bi-egg-fried"></i></div>
                        <img class="tb-item-selecionado-foto d-none" id="imagemSelecionarItem" alt="">
                        <div>
                            <h3 class="h5 fw-bold mb-1" id="nomeSelecionarItem"></h3>
                            <p class="small text-muted mb-2" id="descricaoSelecionarItem"></p>
                            <strong class="text-primary" id="precoSelecionarItem"></strong>
                        </div>
                    </div>
                    <div class="tb-seletor-quantidade my-3">
                        <span class="fw-semibold">Quantidade</span>
                        <div class="tb-controle-quantidade">
                            <button type="button" id="btnQuantidadeMenos" aria-label="Diminuir quantidade"><i class="bi bi-dash-lg"></i></button>
                            <span id="quantidadeSelecionarItem" aria-live="polite">1</span>
                            <button type="button" id="btnQuantidadeMais" aria-label="Aumentar quantidade"><i class="bi bi-plus-lg"></i></button>
                        </div>
                    </div>
                    <div class="form-label fw-semibold">Atalhos rápidos</div>
                    <div class="tb-observacao-atalhos mb-3">
                        <button type="button" class="btn btn-outline-secondary" data-observacao="Sem cebola" aria-pressed="false">+ Sem cebola</button>
                        <button type="button" class="btn btn-outline-secondary" data-observacao="Sem picles" aria-pressed="false">+ Sem picles</button>
                        <button type="button" class="btn btn-outline-secondary" data-observacao="Sem tomate" aria-pressed="false">+ Sem tomate</button>
                        <button type="button" class="btn btn-outline-secondary" data-observacao="Sem maionese" aria-pressed="false">+ Sem maionese</button>
                        <button type="button" class="btn btn-outline-secondary" data-observacao="Sem molho" aria-pressed="false">+ Sem molho</button>
                    </div>
                    <label class="form-label fw-semibold" for="observacaoItem">Observação (opcional)</label>
                    <textarea class="form-control" id="observacaoItem" rows="3" maxlength="255" placeholder="Ex: Sem cebola, sem picles, ponto da carne, tirar algum ingrediente..."></textarea>
                    <div class="form-text text-end"><span id="contadorObservacao">0</span>/255</div>
                </div>
                <div class="modal-footer">
                    <strong id="subtotalSelecionarItem">Subtotal: R$ 0,00</strong>
                    <div class="d-flex gap-2">
                        <button type="button" class="btn btn-outline-secondary btn-lg" data-bs-dismiss="modal">Cancelar</button>
                        <button type="submit" class="btn btn-primary btn-lg">Adicionar ao Pedido</button>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <div class="tb-toast" id="toast" role="status"></div>

    <div class="tb-girar">
        <i class="bi bi-phone-landscape"></i>
        <p>Gire o tablet para a horizontal</p>
    </div>
    <?php endif; ?>

    <?php if ($mesa): ?>
    <div class="modal fade" id="modalTrocarMesa" tabindex="-1" aria-labelledby="modalTrocarMesaTitulo" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered"><form class="modal-content" method="get" action="index.php">
            <div class="modal-header"><h2 class="modal-title fs-5" id="modalTrocarMesaTitulo">Trocar mesa</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button></div>
            <div class="modal-body"><label class="form-label" for="mesaTroca">Número da mesa</label><select class="form-select" name="mesa" id="mesaTroca" required>
                <?php foreach ($mesasAtivas as $numeroMesa): ?>
                    <option value="<?= htmlspecialchars((string)$numeroMesa, ENT_QUOTES, 'UTF-8') ?>" <?= (string)$numeroMesa === (string)$mesa['numero'] ? 'selected' : '' ?>><?= htmlspecialchars((string)$numeroMesa, ENT_QUOTES, 'UTF-8') ?></option>
                <?php endforeach; ?>
            </select></div>
            <div class="modal-footer"><button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button><button class="btn btn-primary" type="submit">Abrir mesa</button></div>
        </form></div>
    </div>
    <?php endif; ?>

    <script>
        const TB_MESA = <?= json_encode($mesa ? (string)$mesa['numero'] : null, $jsonFlags) ?>;
        const TB_STATUS_MESA = <?= json_encode($statusMesa) ?>;
        const TB_CATEGORIAS = <?= json_encode($categorias, $jsonFlags) ?>;
        const TB_PRODUTOS = <?= json_encode($produtos, $jsonFlags) ?>;
        const TB_DESTAQUES = <?= json_encode($destaques) ?>;
    </script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <?php if ($mesa): ?><script src="../assets/js/tablet.js"></script><?php endif; ?>
</body>

</html>
