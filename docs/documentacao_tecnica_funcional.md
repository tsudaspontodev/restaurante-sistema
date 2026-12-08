# Documentação Técnica e Funcional

## 1. Visão geral e arquitetura

O sistema integra operação de salão, autoatendimento, balcão, delivery e acompanhamento gerencial de um restaurante/lanchonete. As telas PHP entregam HTML e consultam o MySQL; ações de tela são executadas por formulários tradicionais ou `fetch()` com JSON. A persistência é feita com PDO e consultas preparadas.

### Stack

- PHP 8+ (páginas renderizadas no servidor e endpoints JSON).
- MySQL/MariaDB, banco `restaurante_db`, charset `utf8mb4`; acesso por PDO.
- HTML5, CSS3, JavaScript Vanilla.
- Bootstrap 5.3.3 e Bootstrap Icons, carregados por CDN.
- Chart.js 4.4.3 no Dashboard e fonte Poppins via Google Fonts no Tablet.
- ViaCEP (`https://viacep.com.br/ws/{cep}/json/`) para preencher endereço a partir do CEP.

### Diretórios principais

| Caminho | Responsabilidade |
|---|---|
| `config/` | Criação/configuração do PDO. `db.php` mantém compatibilidade e inclui `conexao.php`; ambiente pode definir `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER` e `DB_PASS`. |
| `tablet/` | Cardápio digital por mesa e APIs da comanda, envio de pedido e solicitação de fechamento. |
| `caixa/` | Mapa e operação de mesas, clientes, delivery, produtos/categorias e Dashboard; contém APIs de mesa, clientes, delivery e atualização do mapa. |
| `totem/` | Autoatendimento com seleção de consumo, cardápio, carrinho e pagamento. |
| `api/` | Ações compartilhadas do Caixa e finalização do Totem. |
| `assets/css/` | Estilos gerais, Tablet e Totem. |
| `assets/js/` | Interações do Caixa, Tablet e Totem. |
| `database/` | Schema/seeds e scripts de migração. |
| `docs/` | Documentação e materiais de apoio do projeto. |

### Entrada nas telas

- Caixa: `caixa/index.php`.
- Produtos e categorias: `caixa/produtos.php`.
- Clientes: `caixa/clientes.php`.
- Dashboard: `caixa/dashboard.php`.
- Tablet: `cardapio_tablet.php` (o vínculo da mesa é feito no próprio aparelho).
- Totem: `totem/index.php`.

O acesso às telas operacionais agora exige login de operador. A autenticação fica em `login.php`/`logout.php`, as permissões são aplicadas por `includes/auth.php`, e `caixa/usuarios.php` mantém os usuários (exclusivo do gerente). Tablet e Totem continuam públicos para os clientes; seus endpoints não usam a sessão de operador.

O Tablet de mesa usa vínculo persistido em `tablet_dispositivos`: funcionário gerente/atendente valida a credencial pelo gatilho de cinco toques na marca e escolhe uma mesa ativa. O servidor guarda apenas o hash de um token aleatório no banco e envia o token em cookie `HttpOnly`, `SameSite=Strict` por 30 dias. O vínculo também é sincronizado em `$_SESSION`; `localStorage` serve apenas como espelho visual. O envio, a comanda e o pedido de conta identificam a mesa pelo cookie validado, nunca pelo parâmetro `mesa` do navegador. O atalho `cardapio_tablet.php` direciona à tela existente `tablet/index.php`.

### Usuários e permissões

- Execute `database/migracao_usuarios.sql` depois de criar o banco. O usuário inicial é `gerente` com senha `TroqueEstaSenha@123`; altere-a no primeiro acesso em `caixa/usuarios.php`.
- Senhas são gravadas com `password_hash`, login usa `password_verify`, o ID de sessão é renovado no login e as rotas verificam no banco se o operador segue ativo.
- Gerente: acesso às páginas administrativas, pedidos, caixa, relatórios e usuários. Pode criar/editar usuários, trocar função e ativar/inativar; o sistema impede rebaixar/inativar o último gerente ativo.
- Caixa: acesso à operação financeira do Caixa, incluindo recebimentos e pedidos do Totem. Não pode lançar/alterar pedidos, editar cadastro de clientes ou abrir áreas gerenciais.
- Atendente: acesso às operações de pedido e preparo, incluindo pedidos de mesa, delivery e marcação de itens entregues. Não pode acessar relatórios, produtos, usuários ou confirmar recebimentos.
- Como pedidos e caixa compartilham `caixa/index.php`, a tela é compartilhada, mas as ações de pedido e financeiras são autorizadas individualmente nos endpoints do servidor.

## 2. Banco de dados

O schema inicial está em `database/database.sql`. O modelo contém as seis tabelas operacionais abaixo e também `feedbacks`.

| Tabela | Colunas e função | Chaves e vínculos |
|---|---|---|
| `mesas` | `id`, `numero` (único), `status` (`livre`, `ocupada`, `fechamento`). | PK `id`; uma mesa pode ter vários pedidos ao longo do tempo. |
| `categorias` | `id`, `nome`, `ordem`. | PK `id`; uma categoria contém vários produtos. |
| `produtos` | `id`, `id_categoria`, `nome`, `descricao`, `preco`, `imagem_url`, `ativo`. | FK `id_categoria` → `categorias.id`, com `ON DELETE CASCADE`. Produtos vendidos não podem ser excluídos pelo CRUD. |
| `clientes` | `id`, `nome`, `telefone` único, `cep`, `logradouro`, `numero`, `complemento`, `bairro`, `cidade`, `ponto_referencia`, `observacoes`, `criado_em`. | PK `id`; clientes podem ser vinculados a pedidos de delivery. |
| `pedidos` | `id`, `origem`, `tipo_pedido`, `id_cliente`, `taxa_entrega`, `status_delivery`, `tipo_consumo`, `id_mesa`, `forma_pagamento`, `status_conta`, `total`, `data_abertura`, `data_fechamento`. | FK para `mesas.id` (`ON DELETE SET NULL`) e `clientes.id` (`ON DELETE SET NULL`). `origem`: `totem`, `tablet`, `web`; `tipo_pedido`: `mesa`, `totem`, `delivery`; `tipo_consumo`: `local`, `viagem`; conta: `aberta`/`fechada`; delivery: `em_preparo`, `saiu_entrega`, `entregue`, `cancelado`. |
| `itens_pedido` | `id`, `id_pedido`, `id_produto`, `quantidade`, `preco_unitario`, `observacao` (`VARCHAR(255) NULL DEFAULT NULL`), `status_item`, `timestamp_pedido`, `timestamp_entrega`. | FK `id_pedido` → `pedidos.id` (`ON DELETE CASCADE`); FK `id_produto` → `produtos.id` (`ON DELETE RESTRICT`). Item: `na_cozinha` → `entregue`. Preço unitário é fotografado no lançamento. |
| `feedbacks` | `id`, `id_mesa`, `avaliacao` (1–5), `sugestao`, `data_registro`. | FK opcional para mesa (`ON DELETE SET NULL`). A tabela existe, mas não há fluxo de cadastro/consulta nas telas operacionais atuais. |

### Ciclo de status

- Mesa: inicia `livre`; ao abrir ou receber lançamento, fica `ocupada`; o pedido do cliente em fechar a conta muda a mesa para `fechamento`; recebimento no Caixa fecha a conta e libera a mesa como `livre`.
- Item: é lançado como `na_cozinha`; operador marca como `entregue`, gravando `timestamp_entrega`.
- Pedido de mesa: permanece `aberta` até o Caixa fechar a conta; os pedidos do Tablet têm `origem='tablet'` e mesa vinculada. Lançamentos manuais do Caixa usam `origem='web'`.
- Delivery: é criado com `tipo_pedido='delivery'`, `status_delivery='em_preparo'` e conta aberta; avança para `saiu_entrega` e depois `entregue`, quando a conta é fechada.
- Totem: é identificado operacionalmente por `origem='totem'`; pagamento em dinheiro deixa a conta aberta para confirmação do Caixa, enquanto cartão/PIX já fecha a conta. Os itens continuam sujeitos à baixa de entrega.

**Nota sobre `tipo_pedido`:** no schema o padrão é `mesa`. O código de finalização do Totem grava `origem='totem'`, mas não preenche `tipo_pedido`, então esses registros ficam com `tipo_pedido='mesa'` no schema atual. A listagem do Caixa separa Totem por `origem`, não por `tipo_pedido`.

### Scripts de banco

- `database/database.sql`: cria banco, tabelas e dados iniciais demonstrativos.
- `database/migracao_usuarios.sql`: cria a tabela `usuarios` e o gerente inicial (`gerente` / `TroqueEstaSenha@123`). Execute após criar o banco e troque a senha inicial após entrar.
- `database/mesas.sql`: execute após `database/database.sql` em instalações existentes; migra `mesas.numero` para texto, adiciona `ativa`, cria os exemplos 01–10 e a tabela de vínculos de dispositivos. Também garante `pedidos.id_mesa`, a FK usada pelo schema atual.
- `database/migracao_delivery.sql`: cria `clientes` e adiciona campos de delivery a `pedidos` em instalações antigas. O `ALTER TABLE` não é idempotente; executar somente se as colunas ainda não existirem.
- `database/migracao_observacao_item.sql`: garante `itens_pedido.observacao` como `VARCHAR(255)` e pode ajustar o tipo de uma coluna existente.
- `database/seed_historico.sql` e `database/seed_imagens.sql`: dados auxiliares para histórico/imagens de demonstração.

## 3. Funcionalidades por módulo

### Módulo 1 — Cardápio Digital do Tablet (`tablet/`)

1. A mesa é recuperada do token de dispositivo persistido no servidor. Sem vínculo válido, o cliente vê a tela “Aparelho aguardando configuração da equipe”. Em dispositivo touch na orientação retrato, `assets/css/tablet.css` cobre a interface com orientação para girar o aparelho.
2. A barra lateral apresenta categorias com miniatura selecionada entre produtos ativos, quantidade, nomes de produtos e preço mínimo. A consulta exclui categorias sem produtos ativos.
3. “Destaques da Casa” monta um carrossel com até oito produtos, priorizando itens com imagem e volume de vendas; a troca automática é pausada temporariamente durante interação.
4. Grid e carrossel abrem `#modalSelecionarItem`, que mostra foto, nome, descrição, preço, quantidade, subtotal, atalhos de observação e texto livre. Cada produto e observação distinta forma uma linha própria; quantidades com a mesma combinação podem ser agrupadas.
5. O carrinho é mantido em `sessionStorage` por mesa enquanto a sessão do navegador durar. O envio vai para `tablet/api/enviar_pedido.php`; o servidor valida mesa, estado, produto ativo, quantidade e tamanho da observação, consulta o preço no banco e grava itens em `na_cozinha`.
6. “Minha Comanda” atualiza imediatamente após envio e consulta a cada 12 segundos. Separa itens em preparo dos entregues, exibe observações e total, e oferece “Fechar a Conta”. A solicitação muda o status da mesa para `fechamento`; a interface bloqueia novos lançamentos.

Arquivos: `tablet/index.php`, `assets/js/tablet.js`, `assets/css/tablet.css`, `tablet/api/*.php`.

### Módulo 2 — Frente de Caixa e controle operacional (`caixa/index.php`)

- Mapa visual de mesas com status, valor da conta aberta, contagem de itens na cozinha e maior tempo de espera. `assets/js/caixa.js` atualiza o mapa a cada 3 segundos.
- “Abrir Tablet deste aparelho” abre o cardápio; a associação da mesa é feita no próprio aparelho por funcionário autorizado.
- O modal da mesa exibe lançamentos em ordem cronológica, incluindo observação, status, horário, subtotal e controle para marcar entrega. Permite lançar produto ativo direto pelo Caixa; se a mesa estiver livre, abre pedido e ocupa a mesa.
- Ao fechar conta, o total é recalculado no servidor com base nos itens, é gravada a forma de pagamento e a mesa volta a `livre`.
- Bloco de pedidos do Totem é atualizado a cada 20 segundos; permite confirmar pagamento em dinheiro ou cancelar pedidos ainda não pagos e marcar itens entregues quando permitido.
- Bloco de delivery é atualizado a cada 15 segundos; pedidos podem ser despachados (`saiu_entrega`) e confirmados como entregues/recebidos.
- O Caixa inclui modal de novo delivery integrado ao cadastro/busca de clientes.

Arquivos: `caixa/index.php`, `assets/js/caixa.js`, `assets/css/style.css`, `caixa/api_mesa.php`, `caixa/api_status_mesas.php`, `api/caixa_actions.php`, `caixa/api_delivery.php`.

### Módulo 3 — Clientes e Delivery

**Clientes (`caixa/clientes.php`):** busca por nome/telefone com paginação, tabela de endereços, cadastro/edição e exclusão. Telefone é normalizado para dígitos; duplicidade pode ser confirmada para atualizar o registro existente. No CEP, a tela consulta ViaCEP, mostra carregamento e preenche logradouro, bairro e cidade; os campos continuam editáveis/manualizáveis se a consulta falhar. A manutenção também está disponível inline no modal de novo delivery.

**Delivery pelo Caixa:** busca cliente por nome ou telefone, aceita seleção de cadastro ou criação inline, itens e quantidades, taxa, forma de pagamento e campo de troco para dinheiro. O servidor recalcula o subtotal com preços atuais dos produtos e soma a taxa. O fluxo é mostrado em andamento até sair para entrega e ser marcado entregue.

**Limite observado no código:** o formulário inclui `troco` no JSON, mas `caixa/api_delivery.php` não valida nem persiste esse valor; não existe coluna correspondente no schema. A forma de pagamento do delivery aceita `Dinheiro`, `Pix` e `Cartão na Entrega` (grafia própria deste fluxo).

Arquivos: `caixa/clientes.php`, `caixa/api_clientes.php`, `caixa/api_delivery.php`, modal de delivery em `caixa/index.php` e interações em `assets/js/caixa.js`.

### Módulo 4 — Produtos e categorias (`caixa/produtos.php`)

- CRUD de categorias com nome e ordem. Exclusão é recusada quando há produtos vinculados.
- CRUD de produtos com categoria, nome, descrição, preço, URL de imagem e disponibilidade (`ativo`).
- Busca textual e filtros por categoria/disponibilidade; alternância rápida de disponibilidade.
- Exclusão de produto é impedida se houver referência em `itens_pedido`, em conjunto com a regra de FK.
- Edição e criação usam modais customizados; operações AJAX retornam JSON e o formulário também possui caminho de envio tradicional.

Arquivo: `caixa/produtos.php` (lógica PHP, HTML, CSS e handlers JavaScript na mesma página).

### Módulo 5 — Dashboard BI (`caixa/dashboard.php`)

Filtros: hoje, últimos 7 dias (padrão), últimos 30 dias e intervalo customizado, limitado a 366 dias. O painel calcula:

- faturamento, quantidade de contas fechadas e ticket médio usando `pedidos.status_conta='fechada'` e `data_fechamento`;
- tempo médio de entrega e total de entregas com timestamps dos itens;
- séries diárias de faturamento e tempo médio;
- Top 10 de produtos por unidades vendidas e receita.

Gráficos são renderizados com Chart.js. A métrica de tempo é calculada por item (`timestamp_entrega - timestamp_pedido`), não por pedido inteiro.

### Módulo 6 — Totem (`totem/`)

Fluxo de quatro etapas: início/tipo de consumo (local ou viagem), cardápio por categoria, resumo/pagamento e confirmação com senha derivada do ID do pedido. Seleção abre modal com imagem, preço, quantidade e observação; carrinho e resumo preservam observações e separação por produto/observação. O pedido usa preços do banco e valida formas `Dinheiro`, `Cartão Crédito`, `Cartão Débito` ou `PIX`. Em dinheiro, conta fica aberta até confirmação no Caixa; nos demais meios a conta fecha no momento do registro. A tela reinicia após 15 segundos da confirmação ou por 120 segundos de inatividade durante o fluxo.

Arquivos: `totem/index.php`, `assets/js/totem.js`, `assets/css/totem.css`, `api/totem_actions.php`.

## 4. Fluxos ponta a ponta

### A. Pedido de mesa pelo Tablet

1. Cliente acessa `tablet/index.php?mesa=N`; servidor carrega a mesa e o catálogo ativo.
2. Cliente escolhe produto no destaque ou categoria, informa quantidade e observação; itens com observações diferentes continuam separados.
3. Cliente revisa o carrinho e envia. `enviar_pedido.php` trava a mesa durante a operação, rejeita mesa inexistente/em fechamento ou produto indisponível, cria pedido aberto se necessário e grava cada item com preço consultado no banco e status `na_cozinha`.
4. Mesa passa a `ocupada`; a comanda lista itens, observações, subtotais e total. Caixa vê o lançamento no modal da mesa.
5. Caixa marca itens como entregues. Cliente pode solicitar fechamento; mesa passa a `fechamento` e novos pedidos são bloqueados.
6. Caixa recebe a conta, recalcula total, fecha o pedido e libera a mesa.

### B. Pedido lançado pelo Caixa

1. Operador abre a mesa no mapa e escolhe produto ativo e quantidade.
2. `caixa/api_mesa.php?acao=lancar_item` localiza ou cria pedido aberto e grava item em `na_cozinha`; mesa livre vira ocupada.
3. Operador acompanha a mesa, marca cada item entregue e fecha a conta com forma de pagamento.

### C. Pedido Delivery

1. No modal “Novo Pedido Delivery”, operador busca cliente por nome/telefone ou cadastra dados e endereço; CEP pode ser consultado no ViaCEP.
2. Seleciona produtos/quantidades, taxa e pagamento. A interface calcula subtotal e total; informa troco se aplicável.
3. `api_delivery.php` valida cliente/endereço, forma, taxa e produtos, cria/atualiza o cadastro, grava pedido `web`/`delivery` com status `em_preparo`, itens na cozinha e total incluindo taxa.
4. Caixa despacha (`saiu_entrega`) e depois confirma entrega/recebimento; pedido fica `entregue` e conta `fechada`.

## 5. APIs e comunicação assíncrona

Endpoints JSON usam `Content-Type: application/json` e, em geral, `sucesso` booleano com dados ou `erro`. Os parâmetros JSON abaixo são enviados com `Content-Type: application/json`. Salvo indicação, IDs são inteiros positivos e quantidades aceitam de 1 a 50.

| Endpoint / método | Parâmetros | Resposta principal / efeito |
|---|---|---|
| `api/configurar_mesa_tablet.php` — `POST` | JSON `{ acao:'listar_mesas'|'configurar'|'desvincular', login, senha, mesa_id? }`. | Valida gerente/atendente ativo; configura emite cookie de dispositivo por 30 dias, listar retorna mesas ativas e desvincular revoga o token. |
| `tablet/api/enviar_pedido.php` — `POST` | `{ itens: [{ id_produto, quantidade, observacao }] }` | `{ sucesso, id_pedido }`; determina a mesa pelo token do dispositivo validado no servidor, grava pedido/itens e atualiza status. Observação opcional, até 255 caracteres. |
| `tablet/api/comanda_mesa.php` — `GET` | Sem parâmetros de mesa; usa o vínculo validado do dispositivo. | `{ sucesso, mesa, pedido_id, itens_cozinha, itens_entregues, total }`; itens incluem produto, quantidade, preço, observação, horário, status e subtotal. |
| `tablet/api/pedir_conta.php` — `POST` | `{}`; usa o vínculo validado do dispositivo. | `{ sucesso, status: 'fechamento' }`; muda status da mesa, se houver conta aberta. |
| `caixa/api_status_mesas.php` — `GET` | Sem parâmetros. | `{ sucesso, mesas: [...] }`; cada mesa inclui IDs, status, pedido aberto, `qtd_cozinha`, `max_espera` e `valor_parcial`. |
| `caixa/api_mesa.php?id_mesa=N` — `GET` | Query `id_mesa` (ID interno). | `{ sucesso, mesa, pedido_id, itens, itens_cozinha, itens_entregues, total, total_formatado }`. |
| `caixa/api_mesa.php?acao=mapa` — `GET` | Query `acao=mapa`. | `{ sucesso, mesas }`; alternativa de mapa, com valor e quantidade na cozinha. |
| `caixa/api_mesa.php?acao=lancar_item` — `POST` | `{ id_mesa, id_produto, quantidade }`. | `{ sucesso, id_pedido }`; lança produto na conta da mesa, criando-a se necessário. |
| `caixa/api_mesa.php?acao=iniciar_delivery` — `POST` | `{ id_cliente }`. | `{ sucesso, id_pedido }`; rota de compatibilidade para iniciar pedido delivery. |
| `caixa/api_mesa.php?acao=lancar_delivery` — `POST` | `{ id_pedido, id_produto, quantidade }`. | `{ sucesso }`; rota de compatibilidade que adiciona item a delivery aberto. |
| `caixa/api_clientes.php` — `GET` | Lista: `pagina`, `limite` (1–100), `busca`; busca rápida: incluir `busca`. | Lista: `{ sucesso, clientes, total, pagina, paginas }`; modo busca rápida: `{ sucesso, clientes }` (até 10). |
| `caixa/api_clientes.php` — `POST` | Campos do cliente (`nome`, `telefone`, endereço etc.); opcional `id`. Para exclusão: `{ acao:'excluir', id }`. | Grava/atualiza: `{ sucesso, id, cliente }`; telefone duplicado pode retornar HTTP 409 e `duplicado:true`. Exclusão: `{ sucesso }`. |
| `caixa/api_delivery.php` — `GET` | `busca_cliente=texto` para busca; sem parâmetro para listar pedidos em andamento. | Busca: `{ sucesso, clientes }`; listagem: `{ sucesso, pedidos }` com cliente, endereço, itens, estado e totais. |
| `caixa/api_delivery.php` — `POST` | Criar: `{ acao:'criar_pedido', id_cliente?, cliente, itens:[{id_produto,quantidade}], taxa_entrega, forma_pagamento, troco? }`. Atualizar: `{ acao:'atualizar_status', id_pedido, status_delivery }`. | Criação: `{ sucesso, id_pedido, total }`; atualização: `{ sucesso }`. `troco` não é persistido. |
| `api/caixa_actions.php?acao=detalhes_mesa&id_mesa=N` — `GET` | ID interno da mesa. | `{ sucesso, mesa, pedido, itens_cozinha, itens_entregues, total_formatado }`. Rota compartilhada/legada; o modal atual usa `caixa/api_mesa.php`. |
| `api/caixa_actions.php?acao=marcar_entregue` — `POST` | `{ id_item }`. | `{ sucesso, mensagem }`; marca item elegível como entregue e grava horário. |
| `api/caixa_actions.php?acao=abrir_mesa` — `POST` | `{ id_mesa }`. | `{ sucesso }`; ocupa mesa livre e abre pedido. |
| `api/caixa_actions.php?acao=fechar_conta` — `POST` | `{ id_mesa, forma_pagamento }`. | `{ sucesso, mensagem }`; recalcula total, fecha conta e libera mesa. |
| `api/caixa_actions.php?acao=pedidos_totem` — `GET` | Sem parâmetros. | `{ sucesso, pedidos }`; itens, senha, pagamento pendente e minutos de espera. |
| `api/caixa_actions.php?acao=confirmar_pagamento_totem` — `POST` | `{ id_pedido }`. | `{ sucesso, mensagem }`; fecha conta pendente e recalcula total. |
| `api/caixa_actions.php?acao=cancelar_pedido_totem` — `POST` | `{ id_pedido }`. | `{ sucesso, mensagem }`; só cancela/exclui pedido do Totem ainda aberto/não pago. |
| `api/totem_actions.php?acao=finalizar_pedido` — `POST` | `{ tipo_consumo, forma_pagamento, itens:[{id_produto, quantidade, observacao}] }`. | `{ sucesso, id_pedido, pagamento_pendente, senha, total_formatado }`; preços são recalculados no banco. |

### Formulários tradicionais e rotas de página

- `caixa/produtos.php` recebe `POST` urlencoded/FormData com `acao=salvar_categoria`, `excluir_categoria`, `salvar_produto`, `alternar_disponibilidade` ou `excluir_produto`. Quando a chamada é detectada como AJAX, responde JSON `{ sucesso, mensagem }`; no envio tradicional, redireciona e usa mensagem flash. A listagem recebe `GET` com `aba`, `busca`, `categoria_id` e `status`.
- `caixa/clientes.php` é a interface HTML; operações de cliente são realizadas em `caixa/api_clientes.php`.
- `tablet/index.php`, `totem/index.php`, `caixa/index.php` e `caixa/dashboard.php` são páginas renderizadas pelo PHP, não endpoints JSON.

### Atualização das telas

- Tablet: comanda consultada a cada 12 s; após envio, consulta imediata.
- Caixa: mapa a cada 3 s; pedidos delivery a cada 15 s; pedidos do Totem a cada 20 s.
- Clientes: busca com debounce na tela de delivery e paginação/listagem na tela dedicada.

## 6. Observações de implementação

- Valores monetários de pedidos são calculados no servidor a partir de `produtos.preco`; o cliente não é fonte confiável de preço.
- A documentação reflete o código e o schema presentes. Algumas rotas convivem por compatibilidade (`api/caixa_actions.php` e `caixa/api_mesa.php`).
- O script `database/database.sql` contém dados de demonstração; revisar antes de usar como carga inicial de produção.
- `feedbacks` está modelada no banco, mas não há tela/API de feedback identificada.
