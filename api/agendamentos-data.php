<?php

declare(strict_types=1);

session_start();
header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['admin_id'])) {
    http_response_code(401);
    echo json_encode(['total' => 0, 'itens' => []]);
    exit;
}

require_once __DIR__ . '/../config/database.php';

$data = trim($_GET['data'] ?? '');
$dt = DateTimeImmutable::createFromFormat('Y-m-d', $data);

if (!$dt || $dt->format('Y-m-d') !== $data) {
    echo json_encode(['total' => 0, 'itens' => []]);
    exit;
}

$stmt = $pdo->prepare(
    "SELECT a.hora_inicio, c.nome AS cliente_nome, s.nome AS servico_nome, b.nome AS barbeiro_nome
     FROM agendamentos a
     JOIN clientes c ON c.id = a.cliente_id
     JOIN servicos s ON s.id = a.servico_id
     JOIN barbeiros b ON b.id = a.barbeiro_id
     WHERE a.data_agendamento = ?
       AND a.status = 'confirmado'
     ORDER BY a.hora_inicio ASC"
);
$stmt->execute([$data]);
$rows = $stmt->fetchAll();

$itens = array_map(static function (array $r): array {
    return [
        'hora'     => substr((string) $r['hora_inicio'], 0, 5),
        'cliente'  => (string) $r['cliente_nome'],
        'servico'  => (string) $r['servico_nome'],
        'barbeiro' => (string) $r['barbeiro_nome'],
    ];
}, $rows);

echo json_encode([
    'total' => count($itens),
    'itens' => $itens,
]);