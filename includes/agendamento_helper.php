<?php

declare(strict_types=1);

function horaParaMinutos(string $hora): int
{
    [$h, $m] = array_map('intval', explode(':', $hora));
    return ($h * 60) + $m;
}

function minutosParaHora(int $minutos): string
{
    return sprintf('%02d:%02d', intdiv($minutos, 60), $minutos % 60);
}

function haSobreposicao(int $inicioA, int $fimA, int $inicioB, int $fimB): bool
{
    return $inicioA < $fimB && $fimA > $inicioB;
}

function normalizarTelefoneWhatsapp(string $telefone): string
{
    $digitos = preg_replace('/\D+/', '', $telefone) ?? '';
    if ($digitos === '') {
        return '';
    }
    if (strlen($digitos) === 10 || strlen($digitos) === 11) {
        return '55' . $digitos;
    }
    return $digitos;
}

function gerarLinkWhatsapp(string $telefone, string $mensagem): string
{
    $fone = normalizarTelefoneWhatsapp($telefone);
    if ($fone === '') {
        return '#';
    }
    return 'https://wa.me/' . $fone . '?text=' . rawurlencode($mensagem);
}

function obterHorariosDisponiveis(
    PDO $pdo,
    int $servicoId,
    string $data,
    int $barbeiroId,
    int $passoMinutos = 30
): array {
    if ($barbeiroId <= 0) {
        return [];
    }

    $stmtBarb = $pdo->prepare('SELECT 1 FROM barbeiros WHERE id = ? AND ativo = 1 LIMIT 1');
    $stmtBarb->execute([$barbeiroId]);
    if (!$stmtBarb->fetchColumn()) {
        return [];
    }

    $stmt = $pdo->prepare('SELECT duracao_minutos FROM servicos WHERE id = ? AND ativo = 1');
    $stmt->execute([$servicoId]);
    $duracao = (int) $stmt->fetchColumn();

    if ($duracao <= 0) {
        return [];
    }

    $dtData = DateTimeImmutable::createFromFormat('Y-m-d', $data);
    if (!$dtData || $dtData->format('Y-m-d') !== $data) {
        return [];
    }

    $stmtBloq = $pdo->prepare('SELECT 1 FROM datas_bloqueadas WHERE data_bloqueio = ? LIMIT 1');
    $stmtBloq->execute([$data]);
    if ($stmtBloq->fetchColumn()) {
        return [];
    }

    $diaSemana = (int) $dtData->format('w');
    $stmtExp = $pdo->prepare('SELECT * FROM horarios_funcionamento WHERE dia_semana = ?');
    $stmtExp->execute([$diaSemana]);
    $exp = $stmtExp->fetch();

    if (!$exp) {
        return [];
    }

    $abertura = horaParaMinutos($exp['hora_abertura']);
    $fechamento = horaParaMinutos($exp['hora_fechamento']);
    $temIntervalo = !empty($exp['intervalo_inicio']) && !empty($exp['intervalo_fim']);
    $intInicio = $temIntervalo ? horaParaMinutos($exp['intervalo_inicio']) : 0;
    $intFim = $temIntervalo ? horaParaMinutos($exp['intervalo_fim']) : 0;

    $stmtAg = $pdo->prepare(
        "SELECT hora_inicio, hora_fim FROM agendamentos
         WHERE barbeiro_id = ? AND data_agendamento = ? AND status IN ('confirmado', 'concluido')"
    );
    $stmtAg->execute([$barbeiroId, $data]);

    $ocupados = [];
    foreach ($stmtAg->fetchAll() as $ag) {
        $ocupados[] = [
            'inicio' => horaParaMinutos($ag['hora_inicio']),
            'fim'    => horaParaMinutos($ag['hora_fim']),
        ];
    }

    $agora = new DateTimeImmutable('now');
    $ehHoje = ($data === $agora->format('Y-m-d'));
    $minutosAgora = ((int) $agora->format('H') * 60) + (int) $agora->format('i');

    $livres = [];
    for ($slot = $abertura; ($slot + $duracao) <= $fechamento; $slot += $passoMinutos) {
        $fimSlot = $slot + $duracao;

        if ($ehHoje && $slot <= $minutosAgora) {
            continue;
        }

        if ($temIntervalo && haSobreposicao($slot, $fimSlot, $intInicio, $intFim)) {
            continue;
        }

        $conflito = false;
        foreach ($ocupados as $bloco) {
            if (haSobreposicao($slot, $fimSlot, $bloco['inicio'], $bloco['fim'])) {
                $conflito = true;
                break;
            }
        }

        if (!$conflito) {
            $livres[] = minutosParaHora($slot);
        }
    }

    return $livres;
}