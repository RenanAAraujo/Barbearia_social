CREATE DATABASE IF NOT EXISTS barbearia_db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE barbearia_db;

CREATE TABLE usuarios (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nome VARCHAR(100) NOT NULL,
    email VARCHAR(120) NOT NULL UNIQUE,
    senha_hash VARCHAR(255) NOT NULL
);

CREATE TABLE barbeiros (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nome VARCHAR(100) NOT NULL,
    apelido VARCHAR(60) NULL,
    comissao_percentual DECIMAL(5, 2) NOT NULL DEFAULT 50.00,
    ativo TINYINT(1) DEFAULT 1,
    criado_em TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE servicos (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nome VARCHAR(100) NOT NULL,
    duracao_minutos INT NOT NULL,
    preco DECIMAL(10, 2) NOT NULL,
    ativo TINYINT(1) DEFAULT 1
);

CREATE TABLE horarios_funcionamento (
    id INT AUTO_INCREMENT PRIMARY KEY,
    dia_semana TINYINT NOT NULL UNIQUE, -- 0=Dom, 1=Seg, 2=Ter, 3=Qua, 4=Qui, 5=Sex, 6=Sab
    hora_abertura TIME NOT NULL,
    hora_fechamento TIME NOT NULL,
    intervalo_inicio TIME NULL,
    intervalo_fim TIME NULL
);

CREATE TABLE datas_bloqueadas (
    id INT AUTO_INCREMENT PRIMARY KEY,
    data_bloqueio DATE NOT NULL UNIQUE,
    motivo VARCHAR(120) NULL,
    criado_em TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE clientes (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nome VARCHAR(120) NOT NULL,
    telefone VARCHAR(20) NOT NULL UNIQUE,
    criado_em TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE agendamentos (
    id INT AUTO_INCREMENT PRIMARY KEY,
    cliente_id INT NOT NULL,
    servico_id INT NOT NULL,
    barbeiro_id INT NOT NULL,
    data_agendamento DATE NOT NULL,
    hora_inicio TIME NOT NULL,
    hora_fim TIME NOT NULL,
    status ENUM('confirmado', 'concluido', 'cancelado') DEFAULT 'confirmado',
    valor_cobrado DECIMAL(10, 2) NOT NULL,
    criado_em TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_ag_barbeiro_data (barbeiro_id, data_agendamento, status),
    INDEX idx_ag_periodo_barbeiro (data_agendamento, barbeiro_id, status),
    FOREIGN KEY (cliente_id) REFERENCES clientes(id),
    FOREIGN KEY (servico_id) REFERENCES servicos(id),
    FOREIGN KEY (barbeiro_id) REFERENCES barbeiros(id)
);

-- Usuário administrador inicial (senha padrão: password)
INSERT INTO usuarios (nome, email, senha_hash) VALUES
('Barbeiro Chefe', 'admin@barbearia.com', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi');

INSERT INTO barbeiros (nome, apelido, comissao_percentual, ativo) VALUES
('Barbeiro Chefe', 'Chefe', 50.00, 1);

INSERT INTO servicos (nome, duracao_minutos, preco, ativo) VALUES
('Corte Degradê / Social', 30, 40.00, 1),
('Barba Completa com Toalha Quente', 30, 35.00, 1),
('Combo Corte + Barba', 60, 65.00, 1),
('Sobrancelha na Navalha', 15, 15.00, 1);

INSERT INTO horarios_funcionamento (dia_semana, hora_abertura, hora_fechamento, intervalo_inicio, intervalo_fim) VALUES
(1, '09:00:00', '19:00:00', '12:00:00', '13:00:00'),
(2, '09:00:00', '19:00:00', '12:00:00', '13:00:00'),
(3, '09:00:00', '19:00:00', '12:00:00', '13:00:00'),
(4, '09:00:00', '19:00:00', '12:00:00', '13:00:00'),
(5, '09:00:00', '20:00:00', '12:00:00', '13:00:00'),
(6, '08:00:00', '18:00:00', '12:00:00', '13:00:00');