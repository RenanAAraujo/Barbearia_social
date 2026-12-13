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

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['acao'] ?? '') === 'salvar_barbeiro') {
    $idBarbeiro = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
    $nome = trim($_POST['nome'] ?? '');
    $apelido = trim($_POST['apelido'] ?? '');
    $comissaoRaw = str_replace(',', '.', trim($_POST['comissao_percentual'] ?? '50'));
    $comissao = is_numeric($comissaoRaw) ? (float) $comissaoRaw : -1;
    $ativo = isset($_POST['ativo']) ? 1 : 0;

    if ($nome === '' || $comissao < 0 || $comissao > 100) {
        $mensagem = 'Informe o nome do barbeiro e uma comissão válida entre 0% e 100%.';
        $tipoAlerta = 'erro';
    } else {
        if ($idBarbeiro && $ativo === 0) {
            $stmtAtivos = $pdo->prepare('SELECT COUNT(*) FROM barbeiros WHERE ativo = 1 AND id <> ?');
            $stmtAtivos->execute([$idBarbeiro]);
            if ((int) $stmtAtivos->fetchColumn() === 0) {
                $mensagem = 'Não é possível desativar o único barbeiro ativo da barbearia.';
                $tipoAlerta = 'erro';
            }
        }

        if ($tipoAlerta === 'ok') {
            $apelidoSql = $apelido !== '' ? $apelido : null;
            if ($idBarbeiro) {
                $stmt = $pdo->prepare(
                    'UPDATE barbeiros SET nome = ?, apelido = ?, comissao_percentual = ?, ativo = ? WHERE id = ?'
                );
                $stmt->execute([$nome, $apelidoSql, $comissao, $ativo, $idBarbeiro]);
                $mensagem = 'Barbeiro atualizado com sucesso.';
            } else {
                $stmt = $pdo->prepare(
                    'INSERT INTO barbeiros (nome, apelido, comissao_percentual, ativo) VALUES (?, ?, ?, ?)'
                );
                $stmt->execute([$nome, $apelidoSql, $comissao, $ativo]);
                $mensagem = 'Novo barbeiro cadastrado com sucesso.';
            }
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['acao'] ?? '') === 'alternar_status') {
    $idBarbeiro = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
    if ($idBarbeiro) {
        $stmtAtual = $pdo->prepare('SELECT ativo FROM barbeiros WHERE id = ?');
        $stmtAtual->execute([$idBarbeiro]);
        $statusAtual = $stmtAtual->fetchColumn();

        if ($statusAtual !== false) {
            $novoStatus = ((int) $statusAtual === 1) ? 0 : 1;
            if ($novoStatus === 0) {
                $stmtAtivos = $pdo->prepare('SELECT COUNT(*) FROM barbeiros WHERE ativo = 1 AND id <> ?');
                $stmtAtivos->execute([$idBarbeiro]);
                if ((int) $stmtAtivos->fetchColumn() === 0) {
                    $mensagem = 'Mantenha pelo menos um barbeiro ativo para receber agendamentos.';
                    $tipoAlerta = 'erro';
                }
            }
            if ($tipoAlerta === 'ok') {
                $pdo->prepare('UPDATE barbeiros SET ativo = ? WHERE id = ?')->execute([$novoStatus, $idBarbeiro]);
                $mensagem = $novoStatus === 1 ? 'Barbeiro ativado com sucesso.' : 'Barbeiro desativado com sucesso.';
            }
        }
    }
}

$barbeiroEdicao = null;
if (isset($_GET['editar'])) {
    $idEdit = (int) $_GET['editar'];
    $stmtEdit = $pdo->prepare('SELECT * FROM barbeiros WHERE id = ?');
    $stmtEdit->execute([$idEdit]);
    $barbeiroEdicao = $stmtEdit->fetch() ?: null;
}

$barbeiros = $pdo->query(
    "SELECT b.*,
            (SELECT COUNT(*) FROM agendamentos a WHERE a.barbeiro_id = b.id AND a.status = 'concluido') AS total_concluidos,
            (SELECT COUNT(*) FROM agendamentos a WHERE a.barbeiro_id = b.id AND a.status = 'confirmado' AND a.data_agendamento >= CURDATE()) AS proximos_confirmados
     FROM barbeiros b
     ORDER BY b.ativo DESC, b.nome ASC"
)->fetchAll();
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Barbeiros - Painel Barbearia</title>
    <link rel="stylesheet" href="../assets/style.css">
    <style>
        .grid-2 { display: grid; grid-template-columns: minmax(290px, 360px) 1fr; gap: 1.5rem; align-items: start; }
        @media (max-width: 780px) { .grid-2 { grid-template-columns: 1fr; } }
        .checkbox-line { display: flex; align-items: center; gap: 0.5rem; margin-bottom: 1rem; font-weight: 600; }
        .checkbox-line input[type="checkbox"] { width: auto; margin-bottom: 0; }
    </style>
</head>
<body>
<div class="container-wide">
    <header style="display:flex; justify-content:space-between; align-items:center; text-align:left; flex-wrap:wrap; gap:1rem;">
        <div>
            <h1>Equipe de Barbeiros</h1>
            <p>Gerencie profissionais e percentuais de comissão</p>
        </div>
        <div style="display:flex; gap:0.5rem; flex-wrap:wrap;">
            <a href="dashboard.php" class="btn-sm" style="background:var(--surface); color:var(--text); border:1px solid var(--border);">Agenda</a>
            <a href="barbeiros.php" class="btn-sm" style="background:var(--primary); color:#000;">Barbeiros</a>
            <a href="configuracoes.php" class="btn-sm" style="background:var(--surface); color:var(--text); border:1px solid var(--border);">Serviços e Horários</a>
            <a href="relatorio-comissoes.php" class="btn-sm" style="background:var(--surface); color:var(--text); border:1px solid var(--border);">Comissões</a>
            <a href="logout.php" class="btn-sm" style="background:var(--danger); color:#fff;">Sair</a>
        </div>
    </header>

    <?php if ($mensagem !== ''): ?>
        <div class="alert <?= $tipoAlerta === 'ok' ? 'ok' : 'erro' ?>" style="display:block;"><?= htmlspecialchars($mensagem) ?></div>
    <?php endif; ?>

    <div class="grid-2">
        <form method="POST" class="card">
            <input type="hidden" name="acao" value="salvar_barbeiro">
            <input type="hidden" name="id" value="<?= $barbeiroEdicao ? (int) $barbeiroEdicao['id'] : '' ?>">

            <h2 style="margin-bottom: 1rem; font-size: 1.2rem;">
                <?= $barbeiroEdicao ? 'Editar Barbeiro #' . (int) $barbeiroEdicao['id'] : 'Novo Barbeiro' ?>
            </h2>

            <label for="nome">Nome Completo</label>
            <input type="text" id="nome" name="nome" placeholder="Ex: Marcos Oliveira" value="<?= htmlspecialchars($barbeiroEdicao['nome'] ?? '') ?>" required>

            <label for="apelido">Apelido (opcional)</label>
            <input type="text" id="apelido" name="apelido" placeholder="Ex: Marquinhos" value="<?= htmlspecialchars($barbeiroEdicao['apelido'] ?? '') ?>">

            <label for="comissao_percentual">Comissão do Barbeiro (%)</label>
            <input type="number" id="comissao_percentual" name="comissao_percentual" min="0" max="100" step="0.5" value="<?= htmlspecialchars(isset($barbeiroEdicao['comissao_percentual']) ? (string) $barbeiroEdicao['comissao_percentual'] : '50') ?>" required>

            <label class="checkbox-line">
                <input type="checkbox" name="ativo" value="1" <?= (!isset($barbeiroEdicao['ativo']) || (int) $barbeiroEdicao['ativo'] === 1) ? 'checked' : '' ?>>
                Ativo para receber agendamentos
            </label>

            <div style="display:flex; gap:0.6rem;">
                <button type="submit" class="btn-primary"><?= $barbeiroEdicao ? 'Salvar Alterações' : 'Cadastrar Barbeiro' ?></button>
                <?php if ($barbeiroEdicao): ?>
                    <a href="barbeiros.php" class="btn-sm" style="background:var(--border); color:var(--text); display:flex; align-items:center; padding:0 1rem;">Cancelar</a>
                <?php endif; ?>
            </div>
        </form>

        <div class="card">
            <h2 style="margin-bottom: 0.5rem; font-size: 1.2rem;">Profissionais Cadastrados</h2>
            <table>
                <thead>
                    <tr>
                        <th>Profissional</th>
                        <th>Comissão</th>
                        <th>Próximos</th>
                        <th>Concluídos</th>
                        <th>Status</th>
                        <th>Ações</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($barbeiros as $b):
                        $estaAtivo = (int) $b['ativo'] === 1;
                    ?>
                        <tr>
                            <td>
                                <strong><?= htmlspecialchars($b['nome']) ?></strong>
                                <?php if (!empty($b['apelido'])): ?>
                                    <br><span style="color:var(--muted); font-size:0.82rem;"><?= htmlspecialchars($b['apelido']) ?></span>
                                <?php endif; ?>
                            </td>
                            <td><?= number_format((float) $b['comissao_percentual'], 1, ',', '.') ?>%</td>
                            <td><?= (int) $b['proximos_confirmados'] ?></td>
                            <td><?= (int) $b['total_concluidos'] ?></td>
                            <td><span class="badge <?= $estaAtivo ? 'badge-concluido' : 'badge-cancelado' ?>"><?= $estaAtivo ? 'Ativo' : 'Inativo' ?></span></td>
                            <td>
                                <div style="display:flex; gap:0.4rem; flex-wrap:wrap;">
                                    <a href="barbeiros.php?editar=<?= (int) $b['id'] ?>" class="btn-sm" style="background:var(--primary); color:#000;">Editar</a>
                                    <form method="POST" style="margin:0;">
                                        <input type="hidden" name="acao" value="alternar_status">
                                        <input type="hidden" name="id" value="<?= (int) $b['id'] ?>">
                                        <button type="submit" class="btn-sm" style="background:<?= $estaAtivo ? 'var(--danger)' : 'var(--success)' ?>; color:#fff;">
                                            <?= $estaAtivo ? 'Desativar' : 'Ativar' ?>
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
</body>
</html>