<?php

declare(strict_types=1);

session_start();
require_once __DIR__ . '/../config/database.php';

if (!isset($_SESSION['admin_id'])) {
    header('Location: login.php');
    exit;
}

$hoje = date('Y-m-d');
$inicioPadrao = date('Y-m-01');

$dataInicio = trim($_GET['data_inicio'] ?? $inicioPadrao);
$dataFim = trim($_GET['data_fim'] ?? $hoje);
$statusConsiderado = trim($_GET['status'] ?? 'concluido');

$dtIni = DateTimeImmutable::createFromFormat('Y-m-d', $dataInicio);
$dtFim = DateTimeImmutable::createFromFormat('Y-m-d', $dataFim);

if (!$dtIni || $dtIni->format('Y-m-d') !== $dataInicio) {
    $dataInicio = $inicioPadrao;
    $dtIni = new DateTimeImmutable($dataInicio);
}
if (!$dtFim || $dtFim->format('Y-m-d') !== $dataFim) {
    $dataFim = $hoje;
    $dtFim = new DateTimeImmutable($dataFim);
}

$erroPeriodo = '';
if ($dataFim < $dataInicio) {
    $erroPeriodo = 'A data final não pode ser anterior à data inicial.';
}

$statusPermitidos = ['concluido', 'confirmado'];
if (!in_array($statusConsiderado, $statusPermitidos, true)) {
    $statusConsiderado = 'concluido';
}

$linhas = [];
$totais = [
    'atendimentos' => 0,
    'faturamento'  => 0.0,
    'comissao'     => 0.0,
    'barbearia'    => 0.0,
];

if ($erroPeriodo === '') {
    $sql = 'SELECT
                b.id,
                b.nome,
                b.apelido,
                b.comissao_percentual,
                COUNT(a.id) AS total_atendimentos,
                COALESCE(SUM(a.valor_cobrado), 0) AS faturamento_bruto
            FROM barbeiros b
            LEFT JOIN agendamentos a
                ON a.barbeiro_id = b.id
                AND a.data_agendamento BETWEEN ? AND ?
                AND a.status = ?
            GROUP BY b.id, b.nome, b.apelido, b.comissao_percentual
            ORDER BY faturamento_bruto DESC, b.nome ASC';

    $stmt = $pdo->prepare($sql);
    $stmt->execute([$dataInicio, $dataFim, $statusConsiderado]);
    $dados = $stmt->fetchAll();

    foreach ($dados as $row) {
        $qtd = (int) $row['total_atendimentos'];
        $bruto = round((float) $row['faturamento_bruto'], 2);
        $pct = (float) $row['comissao_percentual'];
        $comissaoValor = round($bruto * ($pct / 100), 2);
        $parteBarbearia = round($bruto - $comissaoValor, 2);

        $linhas[] = [
            'nome'         => (string) $row['nome'],
            'apelido'      => (string) ($row['apelido'] ?? ''),
            'pct'          => $pct,
            'atendimentos' => $qtd,
            'bruto'        => $bruto,
            'comissao'     => $comissaoValor,
            'barbearia'    => $parteBarbearia,
        ];

        $totais['atendimentos'] += $qtd;
        $totais['faturamento'] = round($totais['faturamento'] + $bruto, 2);
        $totais['comissao'] = round($totais['comissao'] + $comissaoValor, 2);
        $totais['barbearia'] = round($totais['barbearia'] + $parteBarbearia, 2);
    }
}

$urlExportarCsv = 'exportar-comissoes-csv.php?' . http_build_query([
    'data_inicio' => $dataInicio,
    'data_fim'    => $dataFim,
    'status'      => $statusConsiderado,
]);
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Relatório de Comissões - Painel Barbearia</title>
    <link rel="stylesheet" href="../assets/style.css">
</head>
<body>
<div class="container-wide">
    <header style="display:flex; justify-content:space-between; align-items:center; text-align:left; flex-wrap:wrap; gap:1rem;">
        <div>
            <h1>Faturamento e Comissões</h1>
            <p>Período de <?= htmlspecialchars($dtIni->format('d/m/Y')) ?> até <?= htmlspecialchars($dtFim->format('d/m/Y')) ?></p>
        </div>
        <div style="display:flex; gap:0.5rem; flex-wrap:wrap;">
            <a href="dashboard.php" class="btn-sm" style="background:var(--surface); color:var(--text); border:1px solid var(--border);">Agenda</a>
            <a href="barbeiros.php" class="btn-sm" style="background:var(--surface); color:var(--text); border:1px solid var(--border);">Barbeiros</a>
            <a href="configuracoes.php" class="btn-sm" style="background:var(--surface); color:var(--text); border:1px solid var(--border);">Serviços e Horários</a>
            <a href="relatorio-comissoes.php" class="btn-sm" style="background:var(--primary); color:#000;">Comissões</a>
            <a href="logout.php" class="btn-sm" style="background:var(--danger); color:#fff;">Sair</a>
        </div>
    </header>

    <?php if ($erroPeriodo !== ''): ?>
        <div class="alert erro" style="display:block;"><?= htmlspecialchars($erroPeriodo) ?></div>
    <?php endif; ?>

    <div class="stats">
        <div class="stat-box"><span>Atendimentos no Período</span><strong><?= (int) $totais['atendimentos'] ?></strong></div>
        <div class="stat-box"><span>Faturamento Bruto</span><strong>R$ <?= number_format($totais['faturamento'], 2, ',', '.') ?></strong></div>
        <div class="stat-box"><span>Total Comissões</span><strong>R$ <?= number_format($totais['comissao'], 2, ',', '.') ?></strong></div>
        <div class="stat-box"><span>Parte da Barbearia</span><strong>R$ <?= number_format($totais['barbearia'], 2, ',', '.') ?></strong></div>
    </div>

    <div class="card">
        <form method="GET" style="display:grid; grid-template-columns: repeat(auto-fit, minmax(170px, 1fr)); gap:0.85rem; align-items:end; margin-bottom:1rem;">
            <div>
                <label for="data_inicio">Data Inicial</label>
                <input type="date" id="data_inicio" name="data_inicio" value="<?= htmlspecialchars($dataInicio) ?>" required style="margin-bottom:0;">
            </div>
            <div>
                <label for="data_fim">Data Final</label>
                <input type="date" id="data_fim" name="data_fim" value="<?= htmlspecialchars($dataFim) ?>" required style="margin-bottom:0;">
            </div>
            <div>
                <label for="status">Considerar Status</label>
                <select id="status" name="status" style="margin-bottom:0;">
                    <option value="concluido" <?= $statusConsiderado === 'concluido' ? 'selected' : '' ?>>Concluídos (Realizados)</option>
                    <option value="confirmado" <?= $statusConsiderado === 'confirmado' ? 'selected' : '' ?>>Confirmados (Previstos)</option>
                </select>
            </div>
            <div style="display:flex; gap:0.5rem; flex-wrap:wrap;">
                <button type="submit" class="btn-primary" style="padding:0.75rem 1rem; width:auto;">Calcular</button>
                <a href="relatorio-comissoes.php" class="btn-sm" style="background:var(--border); color:var(--text); display:flex; align-items:center; padding:0 0.85rem;">Mês Atual</a>
                <a href="<?= htmlspecialchars($urlExportarCsv) ?>" class="btn-sm" style="background:var(--success); color:#fff; display:flex; align-items:center; padding:0 0.85rem;">CSV</a>
            </div>
        </form>

        <table>
            <thead>
                <tr>
                    <th>Barbeiro</th>
                    <th>Atendimentos</th>
                    <th>Faturamento</th>
                    <th>% Comissão</th>
                    <th>Comissão a Pagar</th>
                    <th>Saldo Barbearia</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($linhas as $item): ?>
                    <tr>
                        <td>
                            <strong><?= htmlspecialchars($item['nome']) ?></strong>
                            <?php if ($item['apelido'] !== ''): ?>
                                <span style="color:var(--muted); font-size:0.85rem;">(<?= htmlspecialchars($item['apelido']) ?>)</span>
                            <?php endif; ?>
                        </td>
                        <td><?= (int) $item['atendimentos'] ?></td>
                        <td>R$ <?= number_format($item['bruto'], 2, ',', '.') ?></td>
                        <td><?= number_format($item['pct'], 1, ',', '.') ?>%</td>
                        <td><strong style="color:#4ade80;">R$ <?= number_format($item['comissao'], 2, ',', '.') ?></strong></td>
                        <td>R$ <?= number_format($item['barbearia'], 2, ',', '.') ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
</body>
</html>