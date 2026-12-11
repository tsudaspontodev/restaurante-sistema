<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
exigirPermissao(['gerente', 'caixa', 'atendente']);
header('Content-Type: application/json; charset=utf-8');

function cozinhaResponder(array $dados, int $status = 200): never
{
    http_response_code($status);
    echo json_encode($dados, JSON_UNESCAPED_UNICODE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') cozinhaResponder(['sucesso' => false, 'erro' => 'Método não permitido.'], 405);
$dados = json_decode((string)file_get_contents('php://input'), true);
if (!is_array($dados)) cozinhaResponder(['sucesso' => false, 'erro' => 'Dados inválidos.'], 400);
$pedidoId = filter_var($dados['pedido_id'] ?? null, FILTER_VALIDATE_INT);
$itemId = isset($dados['item_id']) ? filter_var($dados['item_id'], FILTER_VALIDATE_INT) : null;
if (!$pedidoId || (isset($dados['item_id']) && !$itemId)) cozinhaResponder(['sucesso' => false, 'erro' => 'Pedido ou item inválido.'], 400);

try {
    if ($itemId) {
        $stmt = $pdo->prepare("UPDATE itens_pedido ip JOIN pedidos p ON p.id = ip.id_pedido
            SET ip.status_item = 'entregue', ip.timestamp_entrega = NOW()
            WHERE ip.id = ? AND ip.id_pedido = ? AND ip.status_item = 'na_cozinha'
              AND p.tipo_pedido IN ('mesa', 'totem', 'delivery')");
        $stmt->execute([$itemId, $pedidoId]);
    } else {
        $stmt = $pdo->prepare("UPDATE itens_pedido ip JOIN pedidos p ON p.id = ip.id_pedido
            SET ip.status_item = 'entregue', ip.timestamp_entrega = NOW()
            WHERE ip.id_pedido = ? AND ip.status_item = 'na_cozinha'
              AND p.tipo_pedido IN ('mesa', 'totem', 'delivery')");
        $stmt->execute([$pedidoId]);
    }
    cozinhaResponder(['sucesso' => true, 'atualizados' => $stmt->rowCount()]);
} catch (Throwable $e) {
    error_log('Falha ao concluir preparo na cozinha: ' . $e->getMessage());
    cozinhaResponder(['sucesso' => false, 'erro' => 'Não foi possível concluir o preparo.'], 500);
}
