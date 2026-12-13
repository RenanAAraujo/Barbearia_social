<?php

declare(strict_types=1);

session_start();
require_once __DIR__ . '/../config/database.php';

if (isset($_SESSION['admin_id'])) {
    header('Location: dashboard.php');
    exit;
}

$erro = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email'] ?? '');
    $senha = $_POST['senha'] ?? '';

    $stmt = $pdo->prepare('SELECT * FROM usuarios WHERE email = ?');
    $stmt->execute([$email]);
    $user = $stmt->fetch();

    if ($user && password_verify($senha, $user['senha_hash'])) {
        $_SESSION['admin_id'] = $user['id'];
        $_SESSION['admin_nome'] = $user['nome'];
        header('Location: dashboard.php');
        exit;
    }
    $erro = 'E-mail ou senha inválidos.';
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - Painel Barbearia</title>
    <link rel="stylesheet" href="../assets/style.css">
</head>
<body>
<div class="container" style="max-width: 400px; margin-top: 4rem;">
    <header><h1>Painel do Barbeiro</h1></header>
    <?php if ($erro): ?>
        <div class="alert erro"><?= htmlspecialchars($erro) ?></div>
    <?php endif; ?>
    <form method="POST" class="card">
        <label>E-mail</label>
        <input type="email" name="email" value="admin@barbearia.com" required>
        <label>Senha</label>
        <input type="password" name="senha" placeholder="Digite sua senha" required>
        <button type="submit" class="btn-primary">Entrar</button>
    </form>
    <p style="text-align:center;"><a href="../index.php" style="color: var(--muted); font-size:0.85rem;">← Voltar ao site</a></p>
</div>
</body>
</html>