<?php

declare(strict_types=1);

session_start();
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/agendamento_helper.php';

if (!isset($_SESSION['admin_id'])) {
    header('Location: login.php');
    exit;
}

if (isset($_GET['acao'], $_GET['id'])) {
    $id = (int) $_GET['id'];
    $novoStatus = $_GET['acao'] === 'concluir' ? 'concluido' : ($_GET['acao'] === 'cancelar' ? 'cancelado' : null);

    if ($novoStatus) {
        $stmt = $pdo->prepare('UPDATE agendamentos SET status = ? WHERE id = ?');
        $stmt->execute([$novoStatus, $id]);
    }

    $redirQuery = http_build_query([
        'data'        => trim($_GET['data'] ?? ''),
        'status'      => trim($_GET['status'] ?? ''),
        'barbeiro_id' => trim($_GET['barbeiro_id'] ?? ''),
        'busca'       => trim($_GET['busca'] ?? ''),
    ]);
    header('Location: dashboard.php' . ($redirQuery !== '' ? '?' . $redirQuery : ''));
    exit;
}

$dataFiltro = trim($_GET['data'] ?? date('Y-m-d'));
$statusFiltro = trim($_GET['status'] ?? '');
$barbeiroFiltro = filter_input(INPUT_GET, 'barbeiro_id', FILTER_VALIDATE_INT) ?: 0;
$buscaCliente = trim($_GET['busca'] ?? '');

$statusPermitidos = ['confirmado', 'concluido', 'cancelado'];
if (!in_array($statusFiltro, $statusPermitidos, true)) {
    $statusFiltro = '';
}

$where = [];
$params = [];

if ($dataFiltro !== '') {
    $dtValido = DateTimeImmutable::createFromFormat('Y-m-d', $dataFiltro);
    if ($dtValido && $dtValido->format('Y-m-d') === $dataFiltro) {
        $where[] = 'a.data_agendamento = ?';
        $params[] = $dataFiltro;
    } else {
        $dataFiltro = '';
    }
}

if ($statusFiltro !== '') {
    $where[] = 'a.status = ?';
    $params[] = $statusFiltro;
}

if ($barbeiroFiltro > 0) {
    $where[] = 'a.barbeiro_id = ?';
    $params[] = $barbeiroFiltro;
}

if ($buscaCliente !== '') {
    $digitosBusca = preg_replace('/\D+/', '', $buscaCliente) ?? '';
    if (strlen($digitosBusca) >= 4 && preg_match('/^[\d\s\-\(\)\+]+$/', $buscaCliente)) {
        $where[] = "REPLACE(REPLACE(REPLACE(REPLACE(c.telefone, ' ', ''), '-', ''), '(', ''), ')', '') LIKE ?";
        $params[] = '%' . $digitosBusca . '%';
    } else {
        $where[] = '(c.nome LIKE ? OR c.telefone LIKE ?)';
        $params[] = '%' . $buscaCliente . '%';
        $params[] = '%' . $buscaCliente . '%';
    }
}

$sql = 'SELECT a.*, c.nome AS cliente_nome, c.telefone, s.nome AS servico_nome, b.nome AS barbeiro_nome
        FROM agendamentos a
        JOIN clientes c ON c.id = a.cliente_id
        JOIN servicos s ON s.id = a.servico_id
        JOIN barbeiros b ON b.id = a.barbeiro_id';

if (!empty($where)) {
    $sql .= ' WHERE ' . implode(' AND ', $where);
}

$sql .= ' ORDER BY a.data_agendamento DESC, a.hora_inicio ASC';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$agendamentos = $stmt->fetchAll();

$barbeirosLista = $pdo->query('SELECT id, nome FROM barbeiros ORDER BY nome ASC')->fetchAll();

$faturamentoConcluido = 0.0;
$previstoDia = 0.0;
foreach ($agendamentos as $ag) {
    if ($ag['status'] === 'concluido') {
        $faturamentoConcluido += (float) $ag['valor_cobrado'];
    }
    if ($ag['status'] !== 'cancelado') {
        $previstoDia += (float) $ag['valor_cobrado'];
    }
}

$filtrosAtuais = [
    'data'        => $dataFiltro,
    'status'      => $statusFiltro,
    'barbeiro_id' => $barbeiroFiltro > 0 ? (string) $barbeiroFiltro : '',
    'busca'       => $buscaCliente,
];
$queryFiltros = http_build_query($filtrosAtuais);
$urlExportarCsv = 'exportar-csv.php?' . $queryFiltros;
$nomeBarbearia = 'Barbearia Clássica';
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Agenda - Painel Barbearia</title>
    <link rel="stylesheet" href="../assets/style.css">
</head>
<body>
<div class="container-wide">
    <header style="display:flex; justify-content:space-between; align-items:center; text-align:left; flex-wrap:wrap; gap:1rem;">
        <div>
            <h1>Agenda da Barbearia</h1>
            <p>Olá, <?= htmlspecialchars((string) $_SESSION['admin_nome']) ?></p>
        </div>
        <div style="display:flex; gap:0.5rem; flex-wrap:wrap;">
            <a href="dashboard.php" class="btn-sm" style="background:var(--primary); color:#000;">Agenda</a>
            <a href="barbeiros.php" class="btn-sm" style="background:var(--surface); color:var(--text); border:1px solid var(--border);">Barbeiros</a>
            <a href="configuracoes.php" class="btn-sm" style="background:var(--surface); color:var(--text); border:1px solid var(--border);">Serviços e Horários</a>
            <a href="relatorio-comissoes.php" class="btn-sm" style="background:var(--surface); color:var(--text); border:1px solid var(--border);">Comissões</a>
            <a href="../index.php" class="btn-sm" style="background:var(--surface); color:var(--text); border:1px solid var(--border);">Página Pública</a>
            <a href="logout.php" class="btn-sm" style="background:var(--danger); color:#fff;">Sair</a>
        </div>
    </header>

    <div class="stats">
        <div class="stat-box">
            <span>Agendamentos Filtrados</span>
            <strong><?= count($agendamentos) ?></strong>
        </div>
        <div class="stat-box">
            <span>Previsto (Não Cancelados)</span>
            <strong>R$ <?= number_format($previstoDia, 2, ',', '.') ?></strong>
        </div>
        <div class="stat-box">
            <span>Faturado (Concluídos)</span>
            <strong>R$ <?= number_format($faturamentoConcluido, 2, ',', '.') ?></strong>
        </div>
    </div>

    <div class="card">
        <form method="GET" style="display:grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap:0.75rem; align-items:end; margin-bottom:1rem;">
            <div>
                <label for="data">Data (vazio = todas)</label>
                <input type="date" id="data" name="data" value="<?= htmlspecialchars($dataFiltro) ?>" style="margin-bottom:0;">
            </div>
            <div>
                <label for="barbeiro_id">Barbeiro</label>
                <select id="barbeiro_id" name="barbeiro_id" style="margin-bottom:0;">
                    <option value="">Todos</option>
                    <?php foreach ($barbeirosLista as $b): ?>
                        <option value="<?= (int) $b['id'] ?>" <?= $barbeiroFiltro === (int) $b['id'] ? 'selected' : '' ?>>
                            <?= htmlspecialchars($b['nome']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label for="status">Status</label>
                <select id="status" name="status" style="margin-bottom:0;">
                    <option value="">Todos</option>
                    <option value="confirmado" <?= $statusFiltro === 'confirmado' ? 'selected' : '' ?>>Confirmado</option>
                    <option value="concluido" <?= $statusFiltro === 'concluido' ? 'selected' : '' ?>>Concluído</option>
                    <option value="cancelado" <?= $statusFiltro === 'cancelado' ? 'selected' : '' ?>>Cancelado</option>
                </select>
            </div>
            <div>
                <label for="busca">Cliente (Nome / Tel)</label>
                <input type="text" id="busca" name="busca" placeholder="Ex: João ou 3599999" value="<?= htmlspecialchars($buscaCliente) ?>" style="margin-bottom:0;">
            </div>
            <div style="display:flex; gap:0.4rem; flex-wrap:wrap;">
                <button type="submit" class="btn-primary" style="padding:0.75rem 0.9rem; width:auto;">Filtrar</button>
                <a href="dashboard.php?data=" class="btn-sm" style="background:var(--border); color:var(--text); display:flex; align-items:center; padding:0 0.75rem;">Tudo</a>
                <a href="<?= htmlspecialchars($urlExportarCsv) ?>" class="btn-sm" style="background:var(--success); color:#fff; display:flex; align-items:center; padding:0 0.75rem;">CSV</a>
            </div>
        </form>

        <table>
            <thead>
                <tr>
                    <th>Data / Hora</th>
                    <th>Cliente</th>
                    <th>Barbeiro</th>
                    <th>Serviço</th>
                    <th>Valor</th>
                    <th>Status</th>
                    <th>Ações</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($agendamentos)): ?>
                    <tr><td colspan="7" style="text-align:center; color:var(--muted);">Nenhum agendamento encontrado.</td></tr>
                <?php endif; ?>
                <?php foreach ($agendamentos as $ag):
                    $dataBr = DateTimeImmutable::createFromFormat('Y-m-d', $ag['data_agendamento'])->format('d/m/Y');
                    $horaBr = substr($ag['hora_inicio'], 0, 5);
                    $sufixoQuery = $queryFiltros !== '' ? '&' . $queryFiltros : '';
                    $linkConcluir = '?acao=concluir&id=' . (int) $ag['id'] . $sufixoQuery;
                    $linkCancelarAcao = '?acao=cancelar&id=' . (int) $ag['id'] . $sufixoQuery;

                    $msgLembrete = "Olá, {$ag['cliente_nome']}! Passando para lembrar do seu agendamento de {$ag['servico_nome']} com {$ag['barbeiro_nome']} na {$nomeBarbearia} no dia {$dataBr} às {$horaBr}.";
                    $msgCancelamento = "Olá, {$ag['cliente_nome']}. Infelizmente precisamos cancelar seu agendamento de {$ag['servico_nome']} no dia {$dataBr} às {$horaBr} na {$nomeBarbearia}. Entre em contato para reagendarmos.";
                    $linkWppLembrete = gerarLinkWhatsapp((string) $ag['telefone'], $msgLembrete);
                    $linkWppCancel = gerarLinkWhatsapp((string) $ag['telefone'], $msgCancelamento);
                ?>
                    <tr>
                        <td>
                            <strong><?= $dataBr ?></strong><br>
                            <span style="color:var(--muted); font-size:0.85rem;"><?= $horaBr ?> - <?= substr($ag['hora_fim'], 0, 5) ?></span>
                        </td>
                        <td>
                            <?= htmlspecialchars($ag['cliente_nome']) ?><br>
                            <span style="color:var(--muted); font-size:0.82rem;"><?= htmlspecialchars($ag['telefone']) ?></span>
                        </td>
                        <td><?= htmlspecialchars($ag['barbeiro_nome']) ?></td>
                        <td><?= htmlspecialchars($ag['servico_nome']) ?></td>
                        <td>R$ <?= number_format((float) $ag['valor_cobrado'], 2, ',', '.') ?></td>
                        <td><span class="badge badge-<?= htmlspecialchars($ag['status']) ?>"><?= ucfirst(htmlspecialchars($ag['status'])) ?></span></td>
                        <td>
                            <div style="display:flex; gap:0.35rem; flex-wrap:wrap;">
                                <?php if ($ag['status'] === 'confirmado'): ?>
                                    <a href="<?= htmlspecialchars($linkWppLembrete) ?>" target="_blank" rel="noopener noreferrer" class="btn-sm" style="background:#15803d; color:#fff;">Lembrete</a>
                                    <a href="<?= htmlspecialchars($linkConcluir) ?>" class="btn-sm" style="background:var(--success); color:#fff;">Concluir</a>
                                    <a href="<?= htmlspecialchars($linkCancelarAcao) ?>" class="btn-sm" style="background:var(--danger); color:#fff;" onclick="return confirm('Cancelar este horário?')">Cancelar</a>
                                <?php elseif ($ag['status'] === 'cancelado'): ?>
                                    <a href="<?= htmlspecialchars($linkWppCancel) ?>" target="_blank" rel="noopener noreferrer" class="btn-sm" style="background:#15803d; color:#fff;">Avisar Cancel.</a>
                                <?php else: ?>
                                    <span style="color:var(--muted); font-size:0.8rem;">—</span>
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
</body>
</html>