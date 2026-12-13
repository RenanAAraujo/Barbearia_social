<?php

declare(strict_types=1);

require_once __DIR__ . '/config/database.php';

$hoje = date('Y-m-d');
$telefoneBruto = $_REQUEST['telefone'] ?? '';
$telefoneLimpo = preg_replace('/\D+/', '', (string) $telefoneBruto) ?? '';

$mensagem = '';
$tipoAlerta = 'ok';
$agendamentos = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['acao'] ?? '') === 'cancelar') {
    $agendamentoId = filter_input(INPUT_POST, 'agendamento_id', FILTER_VALIDATE_INT);

    if (!$agendamentoId || strlen($telefoneLimpo) < 10) {
        $mensagem = 'Dados inválidos para cancelar o agendamento.';
        $tipoAlerta = 'erro';
    } else {
        $stmt = $pdo->prepare(
            "UPDATE agendamentos a
             JOIN clientes c ON c.id = a.cliente_id
             SET a.status = 'cancelado'
             WHERE a.id = ?
               AND c.telefone = ?
               AND a.status = 'confirmado'
               AND a.data_agendamento >= ?"
        );
        $stmt->execute([$agendamentoId, $telefoneLimpo, $hoje]);

        if ($stmt->rowCount() > 0) {
            $mensagem = 'Agendamento cancelado com sucesso. O horário já está disponível para outros clientes.';
            $tipoAlerta = 'ok';
        } else {
            $mensagem = 'Não foi possível cancelar este agendamento (verifique se ele já passou ou já foi alterado).';
            $tipoAlerta = 'erro';
        }
    }
}

if (strlen($telefoneLimpo) >= 10) {
    $stmtBusca = $pdo->prepare(
        'SELECT a.id, a.data_agendamento, a.hora_inicio, a.hora_fim, a.status, a.valor_cobrado,
                c.nome AS cliente_nome, s.nome AS servico_nome, b.nome AS barbeiro_nome
         FROM agendamentos a
         JOIN clientes c ON c.id = a.cliente_id
         JOIN servicos s ON s.id = a.servico_id
         JOIN barbeiros b ON b.id = a.barbeiro_id
         WHERE c.telefone = ?
           AND a.data_agendamento >= ?
         ORDER BY a.data_agendamento ASC, a.hora_inicio ASC'
    );
    $stmtBusca->execute([$telefoneLimpo, $hoje]);
    $agendamentos = $stmtBusca->fetchAll();
} elseif ($telefoneBruto !== '' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    $mensagem = 'Informe um número de telefone válido com DDD (mínimo 10 dígitos).';
    $tipoAlerta = 'erro';
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Meus Agendamentos - Barbearia</title>
    <link rel="stylesheet" href="assets/style.css">
    <style>
        .ag-card { background: #141417; border: 1px solid var(--border); border-radius: 8px; padding: 1rem; margin-bottom: 0.85rem; display: flex; justify-content: space-between; align-items: center; gap: 1rem; flex-wrap: wrap; }
        .ag-info strong { display: block; font-size: 1rem; }
        .ag-meta { color: var(--muted); font-size: 0.88rem; margin-top: 0.2rem; }
        .nav-links { display: flex; justify-content: space-between; font-size: 0.85rem; margin-top: 0.5rem; }
        .nav-links a { color: var(--muted); text-decoration: none; }
        .nav-links a:hover { color: var(--text); }
    </style>
</head>
<body>
<div class="container">
    <header>
        <h1>MEUS AGENDAMENTOS</h1>
        <p>Consulte seus próximos horários ou cancele caso precise</p>
    </header>

    <?php if ($mensagem !== ''): ?>
        <div class="alert <?= $tipoAlerta === 'ok' ? 'ok' : 'erro' ?>" style="display:block;">
            <?= htmlspecialchars($mensagem) ?>
        </div>
    <?php endif; ?>

    <form method="GET" class="card">
        <label for="telefone">Seu WhatsApp / Telefone (com DDD)</label>
        <input type="tel" id="telefone" name="telefone" placeholder="Ex: 35999998888" value="<?= htmlspecialchars((string) $telefoneBruto) ?>" required>
        <button type="submit" class="btn-primary">Buscar Agendamentos</button>
    </form>

    <?php if (strlen($telefoneLimpo) >= 10): ?>
        <div class="card">
            <h2 style="font-size: 1.15rem; margin-bottom: 1rem;">
                Próximos Agendamentos <?= !empty($agendamentos) ? '— ' . htmlspecialchars($agendamentos[0]['cliente_nome']) : '' ?>
            </h2>

            <?php if (empty($agendamentos)): ?>
                <p style="color: var(--muted); font-size: 0.92rem;">Nenhum agendamento encontrado a partir de hoje para este número.</p>
            <?php else: ?>
                <?php foreach ($agendamentos as $ag):
                    $dataFormatada = DateTimeImmutable::createFromFormat('Y-m-d', $ag['data_agendamento'])->format('d/m/Y');
                ?>
                    <div class="ag-card">
                        <div class="ag-info">
                            <strong><?= htmlspecialchars($ag['servico_nome']) ?></strong>
                            <div class="ag-meta">
                                <?= $dataFormatada ?> das <?= substr($ag['hora_inicio'], 0, 5) ?> às <?= substr($ag['hora_fim'], 0, 5) ?> • Com <?= htmlspecialchars($ag['barbeiro_nome']) ?> • R$ <?= number_format((float) $ag['valor_cobrado'], 2, ',', '.') ?>
                            </div>
                            <div style="margin-top: 0.4rem;">
                                <span class="badge badge-<?= htmlspecialchars($ag['status']) ?>"><?= ucfirst(htmlspecialchars($ag['status'])) ?></span>
                            </div>
                        </div>

                        <?php if ($ag['status'] === 'confirmado'): ?>
                            <form method="POST" style="margin:0;" onsubmit="return confirm('Deseja realmente cancelar este agendamento?');">
                                <input type="hidden" name="acao" value="cancelar">
                                <input type="hidden" name="telefone" value="<?= htmlspecialchars($telefoneLimpo) ?>">
                                <input type="hidden" name="agendamento_id" value="<?= (int) $ag['id'] ?>">
                                <button type="submit" class="btn-sm" style="background: var(--danger); color: #fff; padding: 0.55rem 0.9rem;">
                                    Cancelar Horário
                                </button>
                            </form>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <div class="nav-links">
        <a href="index.php">← Novo agendamento</a>
        <a href="admin/login.php">Acesso do Barbeiro</a>
    </div>
</div>
</body>
</html>