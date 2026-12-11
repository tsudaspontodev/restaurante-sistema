<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth.php';
exigirPermissao(['gerente', 'caixa', 'atendente']);
?>
<!doctype html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#111827">
    <title>KDS · Cozinha</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <style>
        :root{color-scheme:dark;--bg:#111827;--panel:#1f2937;--muted:#9ca3af}*{box-sizing:border-box}
        body{background:var(--bg);color:#f9fafb;font-family:system-ui,-apple-system,"Segoe UI",sans-serif;min-height:100vh}
        .topbar{background:#030712;border-bottom:1px solid #374151;position:sticky;top:0;z-index:5}
        .brand{font-weight:800;letter-spacing:.04em}.refresh-meta{font-size:.9rem;color:#d1d5db}
        .filter-btn{font-weight:700;min-height:44px}.filter-btn.active{box-shadow:0 0 0 2px #fff inset}
        .kds-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(min(100%,360px),1fr));gap:1rem;align-items:start}
        .order-card{background:var(--panel);border:1px solid #4b5563;border-top:6px solid var(--source);border-radius:14px;overflow:hidden;box-shadow:0 8px 24px #0005}
        .order-head{padding:1rem 1rem .75rem;display:flex;justify-content:space-between;gap:.75rem;align-items:flex-start}
        .source-badge{font-size:1.05rem;font-weight:900;letter-spacing:.03em;padding:.45rem .65rem;border-radius:8px;display:inline-block}
        .source-mesa{--source:#3b82f6}.source-mesa .source-badge{background:#1d4ed8;color:white}
        .source-totem{--source:#a855f7}.source-totem .source-badge{background:#7e22ce;color:white}
        .source-delivery{--source:#22c55e}.source-delivery .source-badge{background:#15803d;color:white}
        .order-time{color:#d1d5db;font-size:.95rem;margin-top:.4rem}.wait{font-size:1.05rem;font-weight:900;white-space:nowrap;padding:.45rem .65rem;border-radius:9px;background:#065f46;color:#d1fae5}
        .wait.attention{background:#facc15;color:#111827}.wait.urgent{background:#dc2626;color:#fff;animation:pulse 1.2s infinite}
        @keyframes pulse{50%{opacity:.72}}
        .item-list{padding:0 1rem}.kds-item{border-top:1px solid #4b5563;padding:.9rem 0;display:grid;grid-template-columns:58px 1fr auto;gap:.75rem;align-items:start}
        .quantity{font-size:1.55rem;font-weight:900;color:#fbbf24;line-height:1.2}.product-name{font-size:1.25rem;font-weight:750;line-height:1.3;overflow-wrap:anywhere}
        .note{margin-top:.5rem;background:#fef08a;color:#422006;border-left:5px solid #eab308;border-radius:5px;padding:.5rem .65rem;font-size:1rem;font-weight:750;overflow-wrap:anywhere}
        .done-item{min-width:48px;min-height:48px;font-size:1.2rem}.order-footer{padding:.75rem 1rem 1rem}.finish-order{min-height:52px;font-size:1.1rem;font-weight:850}
        .empty-state{border:1px dashed #4b5563;border-radius:14px;padding:3rem 1rem;text-align:center;color:#d1d5db}.empty-state i{font-size:3rem;color:#4ade80}
        .new-order{animation:arrival 1.5s ease-out}@keyframes arrival{0%{box-shadow:0 0 0 5px #facc15,0 0 35px #facc15}100%{box-shadow:0 8px 24px #0005}}
        @media (min-width:1500px){.kds-grid{grid-template-columns:repeat(auto-fill,minmax(410px,1fr))}}
    </style>
</head>
<body>
<header class="topbar py-3">
    <div class="container-fluid px-3 px-lg-4">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
            <div class="brand fs-3"><i class="bi bi-fire text-warning me-2"></i>COZINHA <span class="text-white-50 fs-6">KDS</span></div>
            <div class="d-flex align-items-center gap-3 refresh-meta"><span id="statusFila" role="status">Conectando à fila…</span><span>Atualizado: <time id="ultimaAtualizacao">—</time></span><a href="../caixa/index.php" class="btn btn-outline-light btn-sm"><i class="bi bi-arrow-left me-1"></i>Caixa</a></div>
        </div>
        <div class="d-flex flex-wrap gap-2" id="filtros" role="group" aria-label="Filtrar pedidos">
            <button class="btn btn-light filter-btn active" data-filter="todos">Todos <span class="badge text-bg-dark ms-1" data-count="todos">0</span></button>
            <button class="btn btn-outline-primary filter-btn" data-filter="mesa">Mesas <span class="badge text-bg-dark ms-1" data-count="mesa">0</span></button>
            <button class="btn btn-outline-info filter-btn" data-filter="totem">Totem <span class="badge text-bg-dark ms-1" data-count="totem">0</span></button>
            <button class="btn btn-outline-success filter-btn" data-filter="delivery">Delivery <span class="badge text-bg-dark ms-1" data-count="delivery">0</span></button>
        </div>
    </div>
</header>
<main class="container-fluid px-3 px-lg-4 py-4">
    <div id="alerta" class="alert alert-warning d-none" role="alert"></div>
    <section id="pedidos" class="kds-grid" aria-live="polite"></section>
</main>
<script>
(() => {
    const lista = document.getElementById('pedidos');
    const estado = document.getElementById('statusFila');
    let filtro = 'todos';
    let conhecidos = new Set();
    let primeiroCarregamento = true;
    let cachePedidos = [];
    const escapeHtml = value => String(value ?? '').replace(/[&<>"']/g, char => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#039;'}[char]));
    const origemLabel = pedido => {
        if (pedido.origem === 'mesa') return `MESA ${pedido.mesa || '—'} · PEDIDO #${pedido.id}`;
        if (pedido.origem === 'totem') return `TOTEM #${pedido.id}`;
        return `DELIVERY #${pedido.id}${pedido.cliente ? ` · ${pedido.cliente}` : ''}`;
    };
    const formatarHora = value => {
        const date = new Date(value.replace(' ', 'T') + (value.includes('Z') || /[+-]\d\d:\d\d$/.test(value) ? '' : '-03:00'));
        return Number.isNaN(date.getTime()) ? value : date.toLocaleTimeString('pt-BR', {hour:'2-digit',minute:'2-digit'});
    };
    function render() {
        const visiveis = cachePedidos.filter(p => filtro === 'todos' || p.origem === filtro);
        if (!visiveis.length) {
            lista.innerHTML = `<div class="empty-state"><i class="bi bi-check2-circle"></i><h2 class="h4 mt-2">${cachePedidos.length ? 'Nenhum pedido neste filtro' : 'Cozinha em dia'}</h2><p class="mb-0">${cachePedidos.length ? 'Escolha outra origem para ver pedidos.' : 'Novos pedidos aparecerão aqui automaticamente.'}</p></div>`;
            return;
        }
        lista.innerHTML = visiveis.map(p => `<article class="order-card source-${escapeHtml(p.origem)} ${p.novo ? 'new-order' : ''}" data-order="${p.id}">
            <header class="order-head"><div><span class="source-badge">${escapeHtml(origemLabel(p))}</span><div class="order-time"><i class="bi bi-clock me-1"></i>Pedido às ${escapeHtml(formatarHora(p.horario))}</div></div>
                <div class="wait" data-wait="${p.espera_segundos}"><i class="bi bi-hourglass-split me-1"></i><span>0 min</span></div></header>
            <div class="item-list">${p.itens.map(item => `<div class="kds-item"><div class="quantity">${item.quantidade}x</div><div><div class="product-name">${escapeHtml(item.produto)}</div>${item.observacao.trim() ? `<div class="note"><i class="bi bi-exclamation-triangle-fill me-1"></i>${escapeHtml(item.observacao)}</div>` : ''}</div><button class="btn btn-outline-success done-item" type="button" data-item="${item.id}" aria-label="Concluir ${escapeHtml(item.produto)}" title="Concluir item"><i class="bi bi-check2"></i></button></div>`).join('')}</div>
            <footer class="order-footer"><button class="btn btn-success w-100 finish-order" type="button" data-order-done="${p.id}"><i class="bi bi-check2-all me-2"></i>Pedido Pronto / Concluir Tudo</button></footer>
        </article>`).join('');
        document.querySelectorAll('[data-wait]').forEach(el => { el._baseTime = Date.now(); });
        atualizarContadores(); atualizarTempos();
    }
    function atualizarContadores() {
        document.querySelector('[data-count="todos"]').textContent = cachePedidos.length;
        for (const origem of ['mesa','totem','delivery']) document.querySelector(`[data-count="${origem}"]`).textContent = cachePedidos.filter(p => p.origem === origem).length;
    }
    function atualizarTempos() {
        document.querySelectorAll('[data-wait]').forEach(el => {
            const seconds = Math.max(0, Number(el.dataset.wait) + Math.floor((Date.now() - el._baseTime) / 1000));
            const minutes = Math.floor(seconds / 60); el.querySelector('span').textContent = `${minutes} min`;
            el.classList.toggle('attention', minutes >= 10 && minutes < 20); el.classList.toggle('urgent', minutes >= 20);
        });
    }
    async function atualizar() {
        try {
            const response = await fetch('api_pedidos.php', {headers:{'Accept':'application/json'},cache:'no-store'});
            const data = await response.json(); if (!response.ok || !data.sucesso) throw new Error(data.erro || 'Falha ao consultar pedidos.');
            const atuais = data.pedidos || [];
            const ids = new Set(atuais.map(p => String(p.id)));
            const novos = primeiroCarregamento ? new Set() : new Set([...ids].filter(id => !conhecidos.has(id)));
            cachePedidos = atuais.map(p => ({...p, novo: novos.has(String(p.id))})); conhecidos = ids; primeiroCarregamento = false;
            document.getElementById('ultimaAtualizacao').textContent = new Date().toLocaleTimeString('pt-BR', {hour:'2-digit',minute:'2-digit',second:'2-digit'});
            document.getElementById('alerta').classList.toggle('d-none', novos.size === 0);
            document.getElementById('alerta').textContent = novos.size ? `${novos.size} novo(s) pedido(s) na cozinha` : '';
            estado.textContent = 'Fila sincronizada · atualização automática a cada 5 s'; render();
        } catch (error) { estado.textContent = error.message; }
    }
    async function concluir(pedidoId, itemId, button) {
        button.disabled = true;
        try {
            const response = await fetch('api_concluir_preparo.php', {method:'POST',headers:{'Content-Type':'application/json','Accept':'application/json'},body:JSON.stringify({pedido_id:Number(pedidoId),...(itemId ? {item_id:Number(itemId)} : {})})});
            const data = await response.json(); if (!response.ok || !data.sucesso) throw new Error(data.erro || 'Não foi possível concluir.');
            await atualizar();
        } catch (error) { estado.textContent = error.message; button.disabled = false; }
    }
    document.getElementById('filtros').addEventListener('click', event => {
        const button = event.target.closest('[data-filter]'); if (!button) return;
        filtro = button.dataset.filter;
        document.querySelectorAll('[data-filter]').forEach(b => {b.classList.remove('active','btn-light'); b.classList.add('btn-outline-primary');});
        button.classList.add('active','btn-light'); button.classList.remove('btn-outline-primary'); render();
    });
    lista.addEventListener('click', event => {
        const itemButton = event.target.closest('[data-item]');
        const allButton = event.target.closest('[data-order-done]');
        if (itemButton) concluir(itemButton.closest('[data-order]').dataset.order, itemButton.dataset.item, itemButton);
        if (allButton) concluir(allButton.dataset.orderDone, null, allButton);
    });
    atualizar(); setInterval(atualizar, 5000); setInterval(atualizarTempos, 1000);
})();
</script>
</body>
</html>
