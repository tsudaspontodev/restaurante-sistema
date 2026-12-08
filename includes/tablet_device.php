<?php
declare(strict_types=1);

const TABLET_COOKIE = 'restaurante_tablet_device';
const TABLET_COOKIE_DIAS = 30;

function tabletIniciarSessao(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) return;
    ini_set('session.use_strict_mode', '1');
    session_set_cookie_params([
        'httponly' => true,
        'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'samesite' => 'Strict',
        'path' => '/',
    ]);
    session_start();
}

function tabletCookieOpcoes(int $expira): array
{
    return [
        'expires' => $expira,
        'path' => '/',
        'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'httponly' => true,
        'samesite' => 'Strict',
    ];
}

/** Recupera o vínculo persistido no servidor; localStorage e query string nunca autorizam uma mesa. */
function tabletMesaVinculada(PDO $pdo): ?array
{
    tabletIniciarSessao();
    $token = (string)($_COOKIE[TABLET_COOKIE] ?? '');
    if (!preg_match('/^[a-f0-9]{64}$/', $token)) {
        unset($_SESSION['tablet_mesa_id'], $_SESSION['tablet_mesa_numero']);
        return null;
    }
    $stmt = $pdo->prepare("SELECT m.id, m.numero, m.status
        FROM tablet_dispositivos d JOIN mesas m ON m.id=d.mesa_id
        WHERE d.token_hash=? AND d.expira_em > NOW() AND m.ativa=1 LIMIT 1");
    $stmt->execute([hash('sha256', $token)]);
    $mesa = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    if (!$mesa) {
        setcookie(TABLET_COOKIE, '', tabletCookieOpcoes(time() - 3600));
        unset($_SESSION['tablet_mesa_id'], $_SESSION['tablet_mesa_numero']);
        return null;
    }
    $_SESSION['tablet_mesa_id'] = (int)$mesa['id'];
    $_SESSION['tablet_mesa_numero'] = (string)$mesa['numero'];
    return $mesa;
}

function tabletAtualizarSessao(array $mesa): void
{
    tabletIniciarSessao();
    $_SESSION['tablet_mesa_id'] = (int)$mesa['id'];
    $_SESSION['tablet_mesa_numero'] = (string)$mesa['numero'];
}

function tabletLimparVinculoSessao(): void
{
    tabletIniciarSessao();
    unset($_SESSION['tablet_mesa_id'], $_SESSION['tablet_mesa_numero']);
    setcookie(TABLET_COOKIE, '', tabletCookieOpcoes(time() - 3600));
}

function tabletResponder(array $dados, int $status = 200): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($dados, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}
