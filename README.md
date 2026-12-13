# Sistema de Agendamento para Barbearia

Sistema web completo para gestão de agendamentos em barbearias, desenvolvido em **PHP puro (PDO)**, **MySQL**, **HTML5**, **CSS3** e **JavaScript nativo**. Permite que clientes agendem e cancelem horários online, enquanto o painel administrativo oferece controle de agenda por barbeiro, serviços, expediente, bloqueio de datas, cálculo de comissões e exportação de relatórios em CSV.

---

## Demonstração Online
* **Site de Agendamento:** http://barbearia-classica.nfy.fyi/index.php
* **Painel Administrativo:** http://barbearia-classica.nfy.fyi/admin/login.php
* **Login Demo:** `admin@barbearia.com` | **Senha:** `password`

## Funcionalidades

### Área do Cliente
* **Agendamento Online (`index.php`):** seleção de serviço, barbeiro ativo, data e carregamento dinâmico de horários disponíveis em tempo real.
* **Prevenção de Conflitos:** cálculo automático de disponibilidade considerando duração do serviço, expediente semanal, pausas/intervalos, datas bloqueadas e agendamentos já ocupados para o barbeiro escolhido.
* **Consulta e Cancelamento (`meus-agendamentos.php`):** o cliente consulta seus próximos horários informando o WhatsApp/telefone e pode cancelar agendamentos confirmados.

### Painel Administrativo (`admin/`)
* **Autenticação Segura:** login com sessões PHP e senhas protegidas com hash **bcrypt** (`password_hash` / `password_verify`).
* **Gestão de Agenda (`admin/dashboard.php`):**
  * Filtros combináveis por data, barbeiro, status (`confirmado`, `concluido`, `cancelado`) e busca por nome ou telefone do cliente.
  * Resumo financeiro de agendamentos previstos e concluídos.
  * Botões de ação rápida para concluir, cancelar e abrir o **WhatsApp** com mensagem pronta de lembrete ou aviso de cancelamento.
  * Exportação da agenda filtrada para **CSV** compatível com Excel (`admin/exportar-csv.php`).
* **Equipe de Barbeiros (`admin/barbeiros.php`):** cadastro, edição, ativação/desativação (mantendo histórico de atendimentos) e definição de percentual de comissão por profissional.
* **Serviços, Horários e Bloqueios (`admin/configuracoes.php`):**
  * CRUD de serviços (nome, duração em minutos, preço e status).
  * Configuração de horário de abertura, fechamento e intervalo para cada dia da semana.
  * Bloqueio de datas específicas (feriados/folgas) com alerta em tempo real e confirmação de segurança caso já existam agendamentos confirmados na data.
* **Relatório de Comissões (`admin/relatorio-comissoes.php`):** cálculo de atendimentos, faturamento bruto, comissão a pagar por barbeiro e saldo da barbearia por período, com exportação para CSV (`admin/exportar-comissoes-csv.php`).

---

## Tecnologias Utilizadas

* **Back-end:** PHP 8+ (PDO, Prepared Statements, Transações SQL)
* **Banco de Dados:** MySQL / MariaDB
* **Front-end:** HTML5, CSS3 e JavaScript (Fetch API)

---

## Estrutura de Pastas

```text
barbearia/
├── admin/
│   ├── barbeiros.php
│   ├── configuracoes.php
│   ├── dashboard.php
│   ├── exportar-comissoes-csv.php
│   ├── exportar-csv.php
│   ├── login.php
│   ├── logout.php
│   └── relatorio-comissoes.php
├── api/
│   ├── agendamentos-data.php
│   ├── horarios.php
│   └── reservar.php
├── assets/
│   └── style.css
├── config/
│   └── database.php
├── includes/
│   └── agendamento_helper.php
├── database.sql
├── index.php
└── meus-agendamentos.php
