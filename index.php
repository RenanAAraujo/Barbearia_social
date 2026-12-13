<?php

declare(strict_types=1);

require_once __DIR__ . '/config/database.php';

$servicos = $pdo->query('SELECT * FROM servicos WHERE ativo = 1 ORDER BY nome')->fetchAll();
$barbeiros = $pdo->query('SELECT id, nome, apelido FROM barbeiros WHERE ativo = 1 ORDER BY nome')->fetchAll();
$hoje = date('Y-m-d');
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Agendamento Online - Barbearia</title>
    <link rel="stylesheet" href="assets/style.css">
</head>
<body>
<div class="container">
    <header>
        <h1>BARBEARIA CLÁSSICA</h1>
        <p>Escolha o serviço, o barbeiro, a data e garanta seu horário</p>
    </header>

    <div id="alerta" class="alert"></div>

    <form id="formAgendamento" class="card">
        <label for="servico_id">1. Serviço</label>
        <select id="servico_id" name="servico_id" required>
            <option value="">Selecione um serviço...</option>
            <?php foreach ($servicos as $s): ?>
                <option value="<?= (int) $s['id'] ?>">
                    <?= htmlspecialchars($s['nome']) ?> — R$ <?= number_format((float) $s['preco'], 2, ',', '.') ?> (<?= (int) $s['duracao_minutos'] ?> min)
                </option>
            <?php endforeach; ?>
        </select>

        <label for="barbeiro_id">2. Barbeiro</label>
        <select id="barbeiro_id" name="barbeiro_id" required>
            <option value="">Selecione um barbeiro...</option>
            <?php foreach ($barbeiros as $b):
                $rotuloBarb = !empty($b['apelido']) ? $b['apelido'] . ' (' . $b['nome'] . ')' : $b['nome'];
            ?>
                <option value="<?= (int) $b['id'] ?>">
                    <?= htmlspecialchars($rotuloBarb) ?>
                </option>
            <?php endforeach; ?>
        </select>

        <label for="data">3. Data</label>
        <input type="date" id="data" name="data" min="<?= htmlspecialchars($hoje) ?>" value="<?= htmlspecialchars($hoje) ?>" required>

        <label>4. Horários Disponíveis</label>
        <div id="listaHorarios" class="slots-grid">
            <small style="color: var(--muted); grid-column: 1 / -1;">Selecione serviço e barbeiro para ver os horários.</small>
        </div>
        <input type="hidden" id="hora_inicio" name="hora_inicio" required>

        <label for="nome">5. Seu Nome</label>
        <input type="text" id="nome" name="nome" placeholder="Ex: João Silva" required>

        <label for="telefone">6. WhatsApp (com DDD)</label>
        <input type="tel" id="telefone" name="telefone" placeholder="Ex: 35999998888" required>

        <button type="submit" class="btn-primary">Confirmar Agendamento</button>
    </form>

    <div style="display:flex; justify-content:space-between; font-size:0.85rem;">
        <a href="meus-agendamentos.php" style="color: var(--primary); text-decoration:none; font-weight:600;">
            Consultar ou cancelar meu horário
        </a>
        <a href="admin/login.php" style="color: var(--muted); text-decoration:none;">
            Acesso do Barbeiro
        </a>
    </div>
</div>

<script>
const servicoEl = document.getElementById('servico_id');
const barbeiroEl = document.getElementById('barbeiro_id');
const dataEl = document.getElementById('data');
const listaHorariosEl = document.getElementById('listaHorarios');
const horaInputEl = document.getElementById('hora_inicio');
const alertaEl = document.getElementById('alerta');

async function carregarHorarios() {
    horaInputEl.value = '';
    const servicoId = servicoEl.value;
    const barbeiroId = barbeiroEl.value;
    const data = dataEl.value;

    if (!servicoId || !barbeiroId || !data) {
        listaHorariosEl.innerHTML = '<small style="color: var(--muted); grid-column: 1 / -1;">Selecione serviço e barbeiro para ver os horários.</small>';
        return;
    }

    listaHorariosEl.innerHTML = '<small style="color: var(--muted); grid-column: 1 / -1;">Buscando horários...</small>';

    const params = new URLSearchParams({ servico_id: servicoId, barbeiro_id: barbeiroId, data });
    const res = await fetch(`api/horarios.php?${params.toString()}`);
    const json = await res.json();

    listaHorariosEl.innerHTML = '';

    if (!json.horarios || json.horarios.length === 0) {
        listaHorariosEl.innerHTML = '<small style="color: var(--muted); grid-column: 1 / -1;">Nenhum horário disponível nesta data.</small>';
        return;
    }

    json.horarios.forEach(hora => {
        const btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'slot-btn';
        btn.textContent = hora;
        btn.onclick = () => {
            document.querySelectorAll('.slot-btn').forEach(b => b.classList.remove('selected'));
            btn.classList.add('selected');
            horaInputEl.value = hora;
        };
        listaHorariosEl.appendChild(btn);
    });
}

servicoEl.addEventListener('change', carregarHorarios);
barbeiroEl.addEventListener('change', carregarHorarios);
dataEl.addEventListener('change', carregarHorarios);

document.getElementById('formAgendamento').addEventListener('submit', async (e) => {
    e.preventDefault();
    alertaEl.className = 'alert';

    if (!horaInputEl.value) {
        alertaEl.textContent = 'Selecione um horário disponível antes de confirmar.';
        alertaEl.classList.add('erro');
        return;
    }

    const formData = new FormData(e.target);
    const res = await fetch('api/reservar.php', { method: 'POST', body: formData });
    const json = await res.json();

    alertaEl.textContent = json.mensagem;
    alertaEl.classList.add(json.sucesso ? 'ok' : 'erro');

    if (json.sucesso) {
        e.target.reset();
        dataEl.value = '<?= htmlspecialchars($hoje) ?>';
        listaHorariosEl.innerHTML = '<small style="color: var(--muted); grid-column: 1 / -1;">Selecione serviço e barbeiro para ver os horários.</small>';
    } else {
        carregarHorarios();
    }
});
</script>
</body>
</html>