<?php

declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/agendamento_helper.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['sucesso' => false, 'mensagem' => 'Método não permitido.']);
    exit;
}

$nome = trim($_POST['nome'] ?? '');
$telefone = preg_replace('/\D+/', '', $_POST['telefone'] ?? '') ?? '';
$servicoId = filter_input(INPUT_POST, 'servico_id', FILTER_VALIDATE_INT);
$barbeiroId = filter_input(INPUT_POST, 'barbeiro_id', FILTER_VALIDATE_INT);
$data = $_POST['data'] ?? '';
$horaInicio = $_POST['hora_inicio'] ?? '';

if ($nome === '' || strlen($telefone) < 10 || !$servicoId || !$barbeiroId || !$data || !$horaInicio) {
    http_response_code(400);
    echo json_encode(['sucesso' => false, 'mensagem' => 'Preencha todos os campos corretamente.']);
    exit;
}

try {
    $pdo->beginTransaction();

    $horariosLivres = obterHorariosDisponiveis($pdo, $servicoId, $data, $barbeiroId);
    if (!in_array($horaInicio, $horariosLivres, true)) {
        $pdo->rollBack();
        http_response_code(409);
        echo json_encode(['sucesso' => false, 'mensagem' => 'Este horário acabou de ser ocupado. Escolha outro.']);
        exit;
    }

    $stmtServ = $pdo->prepare('SELECT duracao_minutos, preco FROM servicos WHERE id = ? AND ativo = 1');
    $stmtServ->execute([$servicoId]);
    $servico = $stmtServ->fetch();

    if (!$servico) {
        $pdo->rollBack();
        http_response_code(404);
        echo json_encode(['sucesso' => false, 'mensagem' => 'Serviço inválido.']);
        exit;
    }

    $inicioMin = horaParaMinutos($horaInicio);
    $horaFim = minutosParaHora($inicioMin + (int) $servico['duracao_minutos']);

    $stmtCli = $pdo->prepare('SELECT id FROM clientes WHERE telefone = ?');
    $stmtCli->execute([$telefone]);
    $clienteId = $stmtCli->fetchColumn();

    if ($clienteId) {
        $pdo->prepare('UPDATE clientes SET nome = ? WHERE id = ?')->execute([$nome, $clienteId]);
    } else {
        $pdo->prepare('INSERT INTO clientes (nome, telefone) VALUES (?, ?)')->execute([$nome, $telefone]);
        $clienteId = (int) $pdo->lastInsertId();
    }

    $stmtInsert = $pdo->prepare(
        'INSERT INTO agendamentos (cliente_id, servico_id, barbeiro_id, data_agendamento, hora_inicio, hora_fim, valor_cobrado)
         VALUES (?, ?, ?, ?, ?, ?, ?)'
    );
    $stmtInsert->execute([
        $clienteId,
        $servicoId,
        $barbeiroId,
        $data,
        $horaInicio . ':00',
        $horaFim . ':00',
        $servico['preco'],
    ]);

    $pdo->commit();

    echo json_encode([
        'sucesso'  => true,
        'mensagem' => "Agendamento confirmado para {$data} às {$horaInicio}!",
    ]);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    http_response_code(500);
    echo json_encode(['sucesso' => false, 'mensagem' => 'Erro interno ao processar agendamento.']);
}