<?php

declare(strict_types=1);

session_start();
require_once __DIR__ . '/../config/database.php';

if (!isset($_SESSION['admin_id'])) {
    header('Location: login.php');
    exit;
}

$dataFiltro = trim($_GET['data'] ?? '');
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

$sql = 'SELECT a.data_agendamento, a.hora_inicio, a.hora_fim, a.status, a.valor_cobrado,
               c.nome AS cliente_nome, c.telefone, s.nome AS servico_nome, b.nome AS barbeiro_nome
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

function sanitizarCelulaCsv(string $valor): string
{
    if ($valor !== '' && preg_match('/^[=+\-@\t\r]/', $valor)) {
        return "'" . $valor;
    }
    return $valor;
}

$nomeArquivo = 'agendamentos' . ($dataFiltro !== '' ? '_' . $dataFiltro : '') . '.csv';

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
    'Data',
    'Hora Inicio',
    'Hora Fim',
    'Cliente',
    'Telefone',
    'Barbeiro',
    'Servico',
    'Valor',
    'Status',
], $delimitador);

$rotulosStatus = [
    'confirmado' => 'Confirmado',
    'concluido'  => 'Concluido',
    'cancelado'  => 'Cancelado',
];

foreach ($agendamentos as $ag) {
    $dt = DateTimeImmutable::createFromFormat('Y-m-d', (string) $ag['data_agendamento']);
    $dataFormatada = $dt ? $dt->format('d/m/Y') : (string) $ag['data_agendamento'];
    $valorFormatado = number_format((float) $ag['valor_cobrado'], 2, ',', '.');
    $statusChave = (string) $ag['status'];

    fputcsv($saida, [
        sanitizarCelulaCsv($dataFormatada),
        sanitizarCelulaCsv(substr((string) $ag['hora_inicio'], 0, 5)),
        sanitizarCelulaCsv(substr((string) $ag['hora_fim'], 0, 5)),
        sanitizarCelulaCsv((string) $ag['cliente_nome']),
        sanitizarCelulaCsv((string) $ag['telefone']),
        sanitizarCelulaCsv((string) $ag['barbeiro_nome']),
        sanitizarCelulaCsv((string) $ag['servico_nome']),
        sanitizarCelulaCsv($valorFormatado),
        sanitizarCelulaCsv($rotulosStatus[$statusChave] ?? ucfirst($statusChave)),
    ], $delimitador);
}

fclose($saida);
exit;