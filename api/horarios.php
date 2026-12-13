<?php

declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/agendamento_helper.php';

$servicoId = filter_input(INPUT_GET, 'servico_id', FILTER_VALIDATE_INT);
$barbeiroId = filter_input(INPUT_GET, 'barbeiro_id', FILTER_VALIDATE_INT);
$data = $_GET['data'] ?? '';

if (!$servicoId || !$barbeiroId || !$data) {
    echo json_encode(['horarios' => []]);
    exit;
}

$horarios = obterHorariosDisponiveis($pdo, $servicoId, $data, $barbeiroId);
echo json_encode(['horarios' => $horarios]);