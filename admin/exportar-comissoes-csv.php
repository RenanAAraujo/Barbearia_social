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
}
if (!$dtFim || $dtFim->format('Y-m-d') !== $dataFim) {
    $dataFim = $hoje;
}
if ($dataFim < $dataInicio) {
    [$dataInicio, $dataFim] = [$dataFim, $dataInicio];
}

$statusPermitidos = ['concluido', 'confirmado'];
if (!in_array($statusConsiderado, $statusPermitidos, true)) {
    $statusConsiderado = 'concluido';
}

$sql = 'SELECT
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

function sanitizarCelulaCsv(string $valor): string
{
    if ($valor !== '' && preg_match('/^[=+\-@\t\r]/', $valor)) {
        return "'" . $valor;
    }
    return $valor;
}

$nomeArquivo = "comissoes_{$dataInicio}_a_{$dataFim}.csv";

header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="' . $nomeArquivo . '"');
header('Pragma: no-cache');
header('Expires: 0');

$saida = fopen('php://output', 'wb');
if ($saida === false) {
    exit('Erro ao gerar o arquivo CSV.');
}

fwrite($saida, "\xEF\xBB\xBF");
$delimitador = ';';

fputcsv($saida, [
    'Barbeiro',
    'Apelido',
    'Periodo Inicio',
    'Periodo Fim',
    'Status',
    'Atendimentos',
    'Faturamento',
    'Comissao (%)',
    'Comissao a Pagar',
    'Saldo Barbearia',
], $delimitador);

$totais = [
    'atendimentos' => 0,
    'faturamento'  => 0.0,
    'comissao'     => 0.0,
    'barbearia'    => 0.0,
];

$dtIniFmt = DateTimeImmutable::createFromFormat('Y-m-d', $dataInicio)->format('d/m/Y');
$dtFimFmt = DateTimeImmutable::createFromFormat('Y-m-d', $dataFim)->format('d/m/Y');
$statusLabel = $statusConsiderado === 'confirmado' ? 'Confirmados' : 'Concluidos';

foreach ($dados as $row) {
    $qtd = (int) $row['total_atendimentos'];
    $bruto = round((float) $row['faturamento_bruto'], 2);
    $pct = (float) $row['comissao_percentual'];
    $comissaoValor = round($bruto * ($pct / 100), 2);
    $parteBarbearia = round($bruto - $comissaoValor, 2);

    $totais['atendimentos'] += $qtd;
    $totais['faturamento'] = round($totais['faturamento'] + $bruto, 2);
    $totais['comissao'] = round($totais['comissao'] + $comissaoValor, 2);
    $totais['barbearia'] = round($totais['barbearia'] + $parteBarbearia, 2);

    fputcsv($saida, [
        sanitizarCelulaCsv((string) $row['nome']),
        sanitizarCelulaCsv((string) ($row['apelido'] ?? '')),
        sanitizarCelulaCsv($dtIniFmt),
        sanitizarCelulaCsv($dtFimFmt),
        sanitizarCelulaCsv($statusLabel),
        (string) $qtd,
        sanitizarCelulaCsv(number_format($bruto, 2, ',', '.')),
        sanitizarCelulaCsv(number_format($pct, 1, ',', '.')),
        sanitizarCelulaCsv(number_format($comissaoValor, 2, ',', '.')),
        sanitizarCelulaCsv(number_format($parteBarbearia, 2, ',', '.')),
    ], $delimitador);
}

fputcsv($saida, [
    'TOTAL GERAL',
    '',
    sanitizarCelulaCsv($dtIniFmt),
    sanitizarCelulaCsv($dtFimFmt),
    sanitizarCelulaCsv($statusLabel),
    (string) $totais['atendimentos'],
    sanitizarCelulaCsv(number_format($totais['faturamento'], 2, ',', '.')),
    '',
    sanitizarCelulaCsv(number_format($totais['comissao'], 2, ',', '.')),
    sanitizarCelulaCsv(number_format($totais['barbearia'], 2, ',', '.')),
], $delimitador);

fclose($saida);
exit;