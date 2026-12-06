# EvoFit — Sistema de Gestão para Academias

Sistema web para academias: alunos, planos, mensalidades e pagamentos, alertas de vencimento, treinos com histórico, avaliações físicas com gráfico de evolução, frequência, dashboard e relatórios (com exportação CSV e impressão).

O sistema é **multi-academia**: cada academia cria a própria conta e tem seus próprios usuários e dados, totalmente isolados das demais.

Tecnologias: PHP 8, MySQL/MariaDB, HTML, CSS e JavaScript puro, rodando no XAMPP. Não há dependências externas (npm não é necessário).

---

## Requisitos

- XAMPP com PHP 8.1 ou superior e MariaDB 10.4 ou superior (testado com PHP 8.2.12 e MariaDB 10.4.32).
- Apache e MySQL ligados no painel do XAMPP.

## Instalação (banco novo)

1. Coloque o projeto em `C:\xampp\htdocs\evfit`.
2. Crie o banco importando `database/schema.sql`:
   - pelo phpMyAdmin: aba **Importar** → selecione `database/schema.sql` → **Executar**; ou
   - pelo terminal: `C:\xampp\mysql\bin\mysql.exe -uroot < database\schema.sql`

   O script cria o banco `evfit` e todas as tabelas. Ele não contém dados de exemplo.
3. Se o usuário ou a senha do MySQL não forem os padrões do XAMPP (`root`, sem senha), ajuste `config/database.php`.
4. Acesse **http://localhost/evfit**, clique em **Cadastrar minha academia** e preencha os dados da academia e do primeiro administrador. Ao concluir, o administrador já entra logado.
5. Pelo menu **Usuários**, o administrador cadastra recepcionistas e instrutores da academia.

## Dados de demonstração

Para ter dados prontos para testar ou apresentar, importe `database/demo.sql` **depois** do `schema.sql`:

- pelo phpMyAdmin: selecione o banco `evfit`, aba **Importar** → `database/demo.sql` → **Executar**; ou
- pelo terminal: `C:\xampp\mysql\bin\mysql.exe -uroot --default-character-set=utf8mb4 < database\demo.sql`

O arquivo cria duas academias completas, **Academia Teste A** e **Academia Teste B**, com alunos, planos, mensalidades (em dia, pendentes, vencidas e uma cancelada), pagamentos parciais, treinos com histórico, avaliações e frequência. Tudo é gravado em uma única transação; se as academias de teste já existirem no banco, a importação para logo no início e nada é duplicado.

Contas de teste (senha **TesteEvo2026** para todas):

| Academia | Administrador | Recepcionista | Instrutor |
|---|---|---|---|
| Academia Teste A | admin@academia-teste-a.example | recepcao@academia-teste-a.example | instrutor@academia-teste-a.example |
| Academia Teste B | admin@academia-teste-b.example | recepcao@academia-teste-b.example | instrutor@academia-teste-b.example |

Para remover esses dados depois: `database/scripts/remover_academias_teste.sql` (veja as instruções no próprio arquivo).

## Atualização de um banco que já tem dados

Para quem instalou uma versão anterior (academia única), aplique as migrações **na ordem**, depois de fazer um backup:

```
C:\xampp\mysql\bin\mysqldump.exe -uroot --databases evfit > evfit_backup.sql
C:\xampp\mysql\bin\mysql.exe -uroot < database\migrations\001_multi_academia.sql
C:\xampp\mysql\bin\mysql.exe -uroot < database\migrations\002_tentativas_login.sql
C:\xampp\mysql\bin\mysql.exe -uroot < database\migrations\003_mensalidades_ciclo_cancelamento.sql
```

| Migração | O que faz |
|---|---|
| `001_multi_academia.sql` | Cria a tabela `academias` e uma academia padrão ("Academia Principal"), liga todos os dados existentes a ela e passa o CPF do aluno a ser único por academia. |
| `002_tentativas_login.sql` | Cria a tabela usada no limite de tentativas de login e de cadastro. |
| `003_mensalidades_ciclo_cancelamento.sql` | Acrescenta às mensalidades o ciclo do plano (geração automática) e os dados de cancelamento. |

As migrações não apagam dados e podem ser executadas mais de uma vez. Depois de aplicá-las, os usuários existentes continuam entrando com o mesmo e-mail e senha; o administrador pode renomear a "Academia Principal" em **Minha academia**.

## Perfis de acesso

| Perfil | Acesso |
|---|---|
| Administrador | Tudo, inclusive usuários e dados da academia (**Minha academia**). |
| Recepcionista | Alunos, planos, mensalidades, pagamentos, frequência e relatórios. |
| Instrutor | Alunos (consulta), treinos, exercícios, avaliações e relatórios não financeiros. |

As permissões são verificadas no servidor em todas as páginas; esconder um botão nunca é a única proteção. Cada academia mantém pelo menos um administrador ativo.

## Funcionamento que vale conhecer

- **Isolamento entre academias:** todo dado pertence a uma academia, e a academia vem sempre da sessão do usuário logado. Um registro de outra academia aberto pela URL aparece como "não encontrado".
- **Mensalidades automáticas:** as cobranças de cada ciclo dos planos ativos são criadas ao abrir o dashboard, a lista de mensalidades ou os alertas (o XAMPP não tem agendador), até 7 dias antes do vencimento. Planos de 30, 60, 90, 180 e 360/365 dias são contados em meses de calendário (vencimento sempre no mesmo dia do mês). Também é possível gerar pelo botão **Gerar mensalidades pendentes** e lançar mensalidades avulsas manualmente.
- **Situação da mensalidade:** em dia (paga), pendente (no prazo), vencida (vencimento passou sem pagamento total) ou cancelada (com motivo obrigatório; só sem pagamento registrado).
- **Segurança:** senhas com `password_hash`, consultas preparadas, proteção CSRF em todos os formulários e limite de tentativas: 5 falhas por e-mail ou 20 por IP em 15 minutos bloqueiam novas tentativas por 15 minutos; no cadastro de academia vale ainda o limite de 3 academias por IP por hora.
  Para liberar um bloqueio durante testes: `DELETE FROM tentativas_login;` no phpMyAdmin.
- **Fuso horário:** a aplicação usa `America/Sao_Paulo` (definido em `config/database.php`), independentemente do `php.ini` do XAMPP, que vem com `Europe/Berlin`.

## Estrutura de pastas

```
evfit/
├── config/database.php     conexão com o banco e fuso horário
├── database/
│   ├── schema.sql          estrutura completa (instalação nova)
│   └── migrations/         atualização de bancos existentes
├── includes/               regras de negócio e consultas (um arquivo por módulo)
├── pages/                  páginas do sistema, uma pasta por módulo
├── css/auth.css            estilos (inclui responsividade e impressão)
├── js/                     interações (menu, confirmação, gráfico)
└── index.php               redireciona para o login ou para o dashboard
```

Backups locais do banco ficam em `database/backups/`, que não é versionada.
