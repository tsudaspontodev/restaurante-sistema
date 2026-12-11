<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
exigirPermissao(['gerente', 'caixa', 'atendente']);
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate');
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    header('Allow: GET');
    echo json_encode(['sucesso' => false, 'erro' => 'Método não permitido.'], JSON_UNESCAPED_UNICODE);
    exit;
}

try {
    $stmt = $pdo->query("SELECT p.id AS pedido_id, p.tipo_pedido, p.origem,
                m.numero AS mesa_numero, c.nome AS cliente_nome,
                ip.id AS item_id, ip.quantidade, ip.observacao, ip.timestamp_pedido,
                pr.nome AS produto_nome,
                TIMESTAMPDIFF(SECOND, ip.timestamp_pedido, NOW()) AS espera_segundos
            FROM pedidos p
            INNER JOIN itens_pedido ip ON ip.id_pedido = p.id AND ip.status_item = 'na_cozinha'
            INNER JOIN produtos pr ON pr.id = ip.id_produto
            LEFT JOIN mesas m ON m.id = p.id_mesa
            LEFT JOIN clientes c ON c.id = p.id_cliente
            WHERE p.tipo_pedido IN ('mesa', 'totem', 'delivery')
            ORDER BY ip.timestamp_pedido ASC, p.id ASC, ip.id ASC");

    $pedidos = [];
    foreach ($stmt->fetchAll() as $row) {
        $id = (int)$row['pedido_id'];
        $tipo = ($row['tipo_pedido'] === 'totem' || $row['origem'] === 'totem')
            ? 'totem'
            : (in_array($row['tipo_pedido'], ['mesa', 'delivery'], true) ? $row['tipo_pedido'] : 'mesa');
        if (!isset($pedidos[$id])) {
            $nomeCliente = trim((string)($row['cliente_nome'] ?? ''));
            $primeiroNome = $nomeCliente === '' ? '' : explode(' ', $nomeCliente)[0];
            $pedidos[$id] = [
                'id' => $id,
                'origem' => $tipo,
                'mesa' => $tipo === 'mesa' ? (string)($row['mesa_numero'] ?? '') : null,
                'cliente' => $tipo === 'delivery' ? $primeiroNome : null,
                'horario' => (string)$row['timestamp_pedido'],
                'espera_segundos' => (int)$row['espera_segundos'],
                'itens' => [],
            ];
        }
        $pedidos[$id]['itens'][] = [
            'id' => (int)$row['item_id'],
            'produto' => (string)$row['produto_nome'],
            'quantidade' => (int)$row['quantidade'],
            'observacao' => (string)($row['observacao'] ?? ''),
        ];
    }
    echo json_encode(['sucesso' => true, 'pedidos' => array_values($pedidos), 'atualizado_em' => date(DATE_ATOM)], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
} catch (Throwable $e) {
    error_log('Falha ao carregar fila da cozinha: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['sucesso' => false, 'erro' => 'Não foi possível carregar os pedidos.'], JSON_UNESCAPED_UNICODE);
}
