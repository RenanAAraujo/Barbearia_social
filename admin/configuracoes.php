<?php

declare(strict_types=1);

session_start();
require_once __DIR__ . '/../config/database.php';

if (!isset($_SESSION['admin_id'])) {
    header('Location: login.php');
    exit;
}

$mensagem = '';
$tipoAlerta = 'ok';
$avisoConflitoData = null;
$hoje = date('Y-m-d');

$diasSemana = [
    0 => 'Domingo',
    1 => 'Segunda-feira',
    2 => 'Terça-feira',
    3 => 'Quarta-feira',
    4 => 'Quinta-feira',
    5 => 'Sexta-feira',
    6 => 'Sábado',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['acao'] ?? '') === 'salvar_servico') {
    $idServico = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
    $nome = trim($_POST['nome'] ?? '');
    $duracao = filter_input(INPUT_POST, 'duracao_minutos', FILTER_VALIDATE_INT);
    $precoRaw = str_replace(',', '.', trim($_POST['preco'] ?? '0'));
    $preco = is_numeric($precoRaw) ? (float) $precoRaw : -1;
    $ativo = isset($_POST['ativo']) ? 1 : 0;

    if ($nome === '' || !$duracao || $duracao < 5 || $preco < 0) {
        $mensagem = 'Preencha nome, duração (mínimo 5 min) e preço válidos.';
        $tipoAlerta = 'erro';
    } else {
        if ($idServico) {
            $stmt = $pdo->prepare('UPDATE servicos SET nome = ?, duracao_minutos = ?, preco = ?, ativo = ? WHERE id = ?');
            $stmt->execute([$nome, $duracao, $preco, $ativo, $idServico]);
            $mensagem = 'Serviço atualizado com sucesso.';
        } else {
            $stmt = $pdo->prepare('INSERT INTO servicos (nome, duracao_minutos, preco, ativo) VALUES (?, ?, ?, ?)');
            $stmt->execute([$nome, $duracao, $preco, $ativo]);
            $mensagem = 'Novo serviço cadastrado com sucesso.';
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['acao'] ?? '') === 'salvar_horarios') {
    $diasAtivos = $_POST['ativo_dia'] ?? [];
    $aberturas = $_POST['hora_abertura'] ?? [];
    $fechamentos = $_POST['hora_fechamento'] ?? [];
    $intInicios = $_POST['intervalo_inicio'] ?? [];
    $intFins = $_POST['intervalo_fim'] ?? [];

    try {
        $pdo->beginTransaction();

        foreach ($diasSemana as $diaNum => $rotuloDia) {
            if (!isset($diasAtivos[$diaNum])) {
                $pdo->prepare('DELETE FROM horarios_funcionamento WHERE dia_semana = ?')->execute([$diaNum]);
                continue;
            }

            $hAbre = $aberturas[$diaNum] ?? '09:00';
            $hFecha = $fechamentos[$diaNum] ?? '19:00';
            $iInicio = !empty($intInicios[$diaNum]) ? $intInicios[$diaNum] : null;
            $iFim = !empty($intFins[$diaNum]) ? $intFins[$diaNum] : null;

            $hAbreSql = strlen($hAbre) === 5 ? $hAbre . ':00' : $hAbre;
            $hFechaSql = strlen($hFecha) === 5 ? $hFecha . ':00' : $hFecha;
            $iInicioSql = $iInicio ? (strlen($iInicio) === 5 ? $iInicio . ':00' : $iInicio) : null;
            $iFimSql = $iFim ? (strlen($iFim) === 5 ? $iFim . ':00' : $iFim) : null;

            if ($hFechaSql <= $hAbreSql) {
                throw new RuntimeException("Em {$rotuloDia}, o fechamento deve ser após a abertura.");
            }
            if (($iInicioSql && !$iFimSql) || (!$iInicioSql && $iFimSql)) {
                throw new RuntimeException("Em {$rotuloDia}, preencha início e fim do intervalo ou deixe ambos vazios.");
            }
            if ($iInicioSql && $iFimSql && $iFimSql <= $iInicioSql) {
                throw new RuntimeException("Em {$rotuloDia}, o fim do intervalo deve ser após o início.");
            }

            $sql = 'INSERT INTO horarios_funcionamento (dia_semana, hora_abertura, hora_fechamento, intervalo_inicio, intervalo_fim)
                    VALUES (?, ?, ?, ?, ?)
                    ON DUPLICATE KEY UPDATE
                        hora_abertura = VALUES(hora_abertura),
                        hora_fechamento = VALUES(hora_fechamento),
                        intervalo_inicio = VALUES(intervalo_inicio),
                        intervalo_fim = VALUES(intervalo_fim)';
            $pdo->prepare($sql)->execute([$diaNum, $hAbreSql, $hFechaSql, $iInicioSql, $iFimSql]);
        }

        $pdo->commit();
        $mensagem = 'Horários de funcionamento salvos com sucesso.';
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $mensagem = $e->getMessage();
        $tipoAlerta = 'erro';
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['acao'] ?? '') === 'adicionar_bloqueio') {
    $dataBloqueio = trim($_POST['data_bloqueio'] ?? '');
    $motivo = trim($_POST['motivo'] ?? '');
    $confirmarComAgendamentos = isset($_POST['confirmar_com_agendamentos']);
    $dtBloq = DateTimeImmutable::createFromFormat('Y-m-d', $dataBloqueio);

    if (!$dtBloq || $dtBloq->format('Y-m-d') !== $dataBloqueio) {
        $mensagem = 'Informe uma data válida para bloqueio.';
        $tipoAlerta = 'erro';
    } else {
        $stmtCheck = $pdo->prepare(
            "SELECT COUNT(*) FROM agendamentos WHERE data_agendamento = ? AND status = 'confirmado'"
        );
        $stmtCheck->execute([$dataBloqueio]);
        $qtdConfirmados = (int) $stmtCheck->fetchColumn();

        if ($qtdConfirmados > 0 && !$confirmarComAgendamentos) {
            $avisoConflitoData = [
                'data'   => $dataBloqueio,
                'total'  => $qtdConfirmados,
                'motivo' => $motivo,
            ];
            $mensagem = "Existem {$qtdConfirmados} agendamento(s) confirmado(s) em " . $dtBloq->format('d/m/Y') . '. Confirme para bloquear mesmo assim.';
            $tipoAlerta = 'erro';
        } else {
            $sqlBloq = 'INSERT INTO datas_bloqueadas (data_bloqueio, motivo)
                        VALUES (?, ?)
                        ON DUPLICATE KEY UPDATE motivo = VALUES(motivo)';
            $pdo->prepare($sqlBloq)->execute([$dataBloqueio, $motivo !== '' ? $motivo : null]);
            $mensagem = 'Data bloqueada salva com sucesso.';
            $tipoAlerta = 'ok';
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['acao'] ?? '') === 'remover_bloqueio') {
    $idBloq = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
    if ($idBloq) {
        $pdo->prepare('DELETE FROM datas_bloqueadas WHERE id = ?')->execute([$idBloq]);
        $mensagem = 'Bloqueio de data removido.';
        $tipoAlerta = 'ok';
    }
}

$servicoEdicao = null;
if (isset($_GET['editar_servico'])) {
    $idEdit = (int) $_GET['editar_servico'];
    $stmtEdit = $pdo->prepare('SELECT * FROM servicos WHERE id = ?');
    $stmtEdit->execute([$idEdit]);
    $servicoEdicao = $stmtEdit->fetch() ?: null;
}

$servicos = $pdo->query('SELECT * FROM servicos ORDER BY ativo DESC, nome ASC')->fetchAll();

$horariosAtuais = [];
foreach ($pdo->query('SELECT * FROM horarios_funcionamento')->fetchAll() as $h) {
    $horariosAtuais[(int) $h['dia_semana']] = $h;
}

$stmtDatasBloq = $pdo->prepare('SELECT * FROM datas_bloqueadas WHERE data_bloqueio >= ? ORDER BY data_bloqueio ASC');
$stmtDatasBloq->execute([$hoje]);
$datasBloqueadas = $stmtDatasBloq->fetchAll();
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Serviços e Horários - Painel Barbearia</title>
    <link rel="stylesheet" href="../assets/style.css">
    <style>
        .grid-2 { display: grid; grid-template-columns: repeat(auto-fit, minmax(340px, 1fr)); gap: 1.5rem; align-items: start; }
        .row-inline { display: grid; grid-template-columns: 1fr 1fr; gap: 0.75rem; }
        .checkbox-line { display: flex; align-items: center; gap: 0.5rem; margin-bottom: 1rem; font-weight: 600; }
        .checkbox-line input[type="checkbox"] { width: auto; margin-bottom: 0; }
        .dia-card { background: #141417; border: 1px solid var(--border); border-radius: 8px; padding: 1rem; margin-bottom: 0.85rem; }
        .dia-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 0.75rem; }
        .dia-header label { margin-bottom: 0; cursor: pointer; display: flex; align-items: center; gap: 0.5rem; }
        .dia-header input[type="checkbox"] { width: auto; margin-bottom: 0; }
        .dia-campos { display: grid; grid-template-columns: repeat(auto-fit, minmax(120px, 1fr)); gap: 0.6rem; }
        .dia-campos input { margin-bottom: 0; padding: 0.55rem; font-size: 0.9rem; }
        .dia-campos label { font-size: 0.78rem; color: var(--muted); }
    </style>
</head>
<body>
<div class="container-wide">
    <header style="display:flex; justify-content:space-between; align-items:center; text-align:left; flex-wrap:wrap; gap:1rem;">
        <div>
            <h1>Serviços e Horários</h1>
            <p>Configure catálogo, expediente semanal e bloqueios de data</p>
        </div>
        <div style="display:flex; gap:0.5rem; flex-wrap:wrap;">
            <a href="dashboard.php" class="btn-sm" style="background:var(--surface); color:var(--text); border:1px solid var(--border);">Agenda</a>
            <a href="barbeiros.php" class="btn-sm" style="background:var(--surface); color:var(--text); border:1px solid var(--border);">Barbeiros</a>
            <a href="configuracoes.php" class="btn-sm" style="background:var(--primary); color:#000;">Serviços e Horários</a>
            <a href="relatorio-comissoes.php" class="btn-sm" style="background:var(--surface); color:var(--text); border:1px solid var(--border);">Comissões</a>
            <a href="logout.php" class="btn-sm" style="background:var(--danger); color:#fff;">Sair</a>
        </div>
    </header>

    <?php if ($mensagem !== ''): ?>
        <div class="alert <?= $tipoAlerta === 'ok' ? 'ok' : 'erro' ?>" style="display:block;"><?= htmlspecialchars($mensagem) ?></div>
    <?php endif; ?>

    <div class="grid-2">
        <div>
            <form method="POST" class="card">
                <input type="hidden" name="acao" value="salvar_servico">
                <input type="hidden" name="id" value="<?= $servicoEdicao ? (int) $servicoEdicao['id'] : '' ?>">

                <h2 style="margin-bottom: 1rem; font-size: 1.2rem;">
                    <?= $servicoEdicao ? 'Editar Serviço #' . (int) $servicoEdicao['id'] : 'Novo Serviço' ?>
                </h2>

                <label for="nome">Nome do Serviço</label>
                <input type="text" id="nome" name="nome" placeholder="Ex: Corte Navalhado" value="<?= htmlspecialchars($servicoEdicao['nome'] ?? '') ?>" required>

                <div class="row-inline">
                    <div>
                        <label for="duracao_minutos">Duração (min)</label>
                        <input type="number" id="duracao_minutos" name="duracao_minutos" min="5" step="5" value="<?= htmlspecialchars((string) ($servicoEdicao['duracao_minutos'] ?? '30')) ?>" required>
                    </div>
                    <div>
                        <label for="preco">Preço (R$)</label>
                        <input type="text" id="preco" name="preco" placeholder="45.00" value="<?= htmlspecialchars(isset($servicoEdicao['preco']) ? number_format((float) $servicoEdicao['preco'], 2, '.', '') : '') ?>" required>
                    </div>
                </div>

                <label class="checkbox-line">
                    <input type="checkbox" name="ativo" value="1" <?= (!isset($servicoEdicao['ativo']) || (int) $servicoEdicao['ativo'] === 1) ? 'checked' : '' ?>>
                    Serviço ativo para agendamento online
                </label>

                <div style="display:flex; gap:0.6rem;">
                    <button type="submit" class="btn-primary"><?= $servicoEdicao ? 'Salvar Alterações' : 'Cadastrar Serviço' ?></button>
                    <?php if ($servicoEdicao): ?>
                        <a href="configuracoes.php" class="btn-sm" style="background:var(--border); color:var(--text); display:flex; align-items:center; padding:0 1rem;">Cancelar</a>
                    <?php endif; ?>
                </div>
            </form>

            <div class="card">
                <h2 style="margin-bottom: 0.5rem; font-size: 1.2rem;">Serviços Cadastrados</h2>
                <table>
                    <thead>
                        <tr>
                            <th>Serviço</th>
                            <th>Tempo</th>
                            <th>Preço</th>
                            <th>Status</th>
                            <th>Ação</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($servicos as $s): ?>
                            <tr>
                                <td><?= htmlspecialchars($s['nome']) ?></td>
                                <td><?= (int) $s['duracao_minutos'] ?> min</td>
                                <td>R$ <?= number_format((float) $s['preco'], 2, ',', '.') ?></td>
                                <td><span class="badge <?= (int) $s['ativo'] === 1 ? 'badge-concluido' : 'badge-cancelado' ?>"><?= (int) $s['ativo'] === 1 ? 'Ativo' : 'Inativo' ?></span></td>
                                <td><a href="configuracoes.php?editar_servico=<?= (int) $s['id'] ?>" class="btn-sm" style="background:var(--primary); color:#000;">Editar</a></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <div>
            <form method="POST" class="card">
                <input type="hidden" name="acao" value="salvar_horarios">
                <h2 style="margin-bottom: 0.4rem; font-size: 1.2rem;">Horários de Funcionamento</h2>
                <p style="color:var(--muted); font-size:0.85rem; margin-bottom:1rem;">Desmarque um dia para deixar fechado.</p>

                <?php foreach ($diasSemana as $diaNum => $rotuloDia):
                    $cfg = $horariosAtuais[$diaNum] ?? null;
                    $aberto = $cfg !== null;
                    $hAbre = $aberto ? substr($cfg['hora_abertura'], 0, 5) : '09:00';
                    $hFecha = $aberto ? substr($cfg['hora_fechamento'], 0, 5) : '19:00';
                    $iIni = ($aberto && !empty($cfg['intervalo_inicio'])) ? substr($cfg['intervalo_inicio'], 0, 5) : '';
                    $iFim = ($aberto && !empty($cfg['intervalo_fim'])) ? substr($cfg['intervalo_fim'], 0, 5) : '';
                ?>
                    <div class="dia-card">
                        <div class="dia-header">
                            <label>
                                <input type="checkbox" name="ativo_dia[<?= $diaNum ?>]" value="1" <?= $aberto ? 'checked' : '' ?>>
                                <strong><?= $rotuloDia ?></strong>
                            </label>
                            <span style="font-size:0.8rem; color:<?= $aberto ? '#86efac' : 'var(--muted)' ?>;"><?= $aberto ? 'Aberto' : 'Fechado' ?></span>
                        </div>
                        <div class="dia-campos">
                            <div><label>Abertura</label><input type="time" name="hora_abertura[<?= $diaNum ?>]" value="<?= $hAbre ?>"></div>
                            <div><label>Fechamento</label><input type="time" name="hora_fechamento[<?= $diaNum ?>]" value="<?= $hFecha ?>"></div>
                            <div><label>Início Pausa</label><input type="time" name="intervalo_inicio[<?= $diaNum ?>]" value="<?= $iIni ?>"></div>
                            <div><label>Fim Pausa</label><input type="time" name="intervalo_fim[<?= $diaNum ?>]" value="<?= $iFim ?>"></div>
                        </div>
                    </div>
                <?php endforeach; ?>

                <button type="submit" class="btn-primary">Salvar Horários da Semana</button>
            </form>

            <div class="card">
                <h2 style="margin-bottom: 0.4rem; font-size: 1.2rem;">Bloquear Datas Específicas</h2>
                <p style="color:var(--muted); font-size:0.85rem; margin-bottom:1rem;">Feriados ou folgas pontuais anulam o expediente normal daquele dia.</p>

                <form method="POST" style="display:flex; flex-direction:column; gap:0.75rem; margin-bottom:1rem;">
                    <input type="hidden" name="acao" value="adicionar_bloqueio">
                    <div style="display:grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap:0.75rem; align-items:end;">
                        <div>
                            <label for="data_bloqueio">Data</label>
                            <input type="date" id="data_bloqueio" name="data_bloqueio" min="<?= htmlspecialchars($hoje) ?>" value="<?= htmlspecialchars($avisoConflitoData['data'] ?? '') ?>" required style="margin-bottom:0;">
                        </div>
                        <div>
                            <label for="motivo">Motivo (opcional)</label>
                            <input type="text" id="motivo" name="motivo" placeholder="Ex: Feriado / Folga" value="<?= htmlspecialchars($avisoConflitoData['motivo'] ?? '') ?>" style="margin-bottom:0;">
                        </div>
                        <button type="submit" class="btn-primary" style="padding:0.75rem;">Bloquear Data</button>
                    </div>

                    <div id="avisoDataAgendamentos" style="display:none; background:rgba(217, 119, 6, 0.15); border:1px solid var(--primary); color:#fcd34d; padding:0.75rem; border-radius:6px; font-size:0.88rem;"></div>

                    <?php if ($avisoConflitoData !== null): ?>
                        <label class="checkbox-line" style="margin-bottom:0; color:#fca5a5;">
                            <input type="checkbox" name="confirmar_com_agendamentos" value="1" required>
                            Estou ciente dos <?= (int) $avisoConflitoData['total'] ?> agendamento(s) confirmado(s) nessa data e quero bloquear mesmo assim.
                        </label>
                    <?php endif; ?>
                </form>

                <table>
                    <thead>
                        <tr>
                            <th>Data</th>
                            <th>Motivo</th>
                            <th>Ação</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($datasBloqueadas)): ?>
                            <tr><td colspan="3" style="text-align:center; color:var(--muted);">Nenhuma data bloqueada futura.</td></tr>
                        <?php else: ?>
                            <?php foreach ($datasBloqueadas as $bloq):
                                $dataBr = DateTimeImmutable::createFromFormat('Y-m-d', $bloq['data_bloqueio'])->format('d/m/Y');
                            ?>
                                <tr>
                                    <td><strong><?= $dataBr ?></strong></td>
                                    <td><?= htmlspecialchars((string) ($bloq['motivo'] ?: 'Bloqueio manual')) ?></td>
                                    <td>
                                        <form method="POST" style="margin:0;" onsubmit="return confirm('Remover o bloqueio desta data?');">
                                            <input type="hidden" name="acao" value="remover_bloqueio">
                                            <input type="hidden" name="id" value="<?= (int) $bloq['id'] ?>">
                                            <button type="submit" class="btn-sm" style="background:var(--danger); color:#fff;">Remover</button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<script>
const inputDataBloq = document.getElementById('data_bloqueio');
const avisoDataEl = document.getElementById('avisoDataAgendamentos');

async function verificarAgendamentosNaData() {
    const data = inputDataBloq.value;
    avisoDataEl.style.display = 'none';
    avisoDataEl.innerHTML = '';
    if (!data) return;

    try {
        const res = await fetch(`../api/agendamentos-data.php?data=${encodeURIComponent(data)}`);
        if (!res.ok) return;
        const json = await res.json();

        if (json.total > 0) {
            const resumo = json.itens
                .slice(0, 4)
                .map(item => `${item.hora} - ${item.cliente} (${item.barbeiro})`)
                .join(' • ');
            const extra = json.total > 4 ? ` e mais ${json.total - 4}` : '';

            avisoDataEl.innerHTML = `
                <strong>Atenção:</strong> existem <strong>${json.total}</strong> agendamento(s) confirmado(s) nesta data.<br>
                <span style="font-size:0.82rem; color:var(--text);">${resumo}${extra}</span>
            `;
            avisoDataEl.style.display = 'block';
        }
    } catch (e) {}
}

inputDataBloq.addEventListener('change', verificarAgendamentosNaData);
if (inputDataBloq.value) {
    verificarAgendamentosNaData();
}
</script>
</body>
</html>