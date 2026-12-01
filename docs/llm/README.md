# MyAAC 1.9.7: ambiente local Canary

## Localização e arquitetura

- MyAAC 1.9.7: `/home/jcsr/projects/tibia/myaac-1.9.7`.
- URL local: `http://localhost:8081`; o PHP escuta somente em `127.0.0.1`.
- PHP CLI 8.4.26; `pdo_mysql`, `xml`, `dom` e `json` estão disponíveis. GD é opcional e não está instalado.
- MariaDB 11.4 isolado no container `myaac197-test-db`, publicado apenas em `127.0.0.1:3307`, schema `myaac197_dev`. O banco contém schema Canary e MyAAC, sem contas ou personagens copiados do servidor ativo. A conta insegura de teste foi removida; restou apenas o cadastro administrativo local.
- Canary ativo: container `otbr-server-1`; seus dados ficam sob `/canary`. O container tem um volume em `/data`, sem bind mount do checkout do host. MyAAC usa o adaptador local `canary-adapter/config.lua` e arquivos de dados copiados do container para `canary-data/`; nada foi escrito no container ou checkout Canary.
- `config.local.php` guarda a credencial do banco local; não deve ser versionado nem publicado.

## Iniciar e parar

No WSL Ubuntu-24.04, iniciar o banco se estiver parado e o PHP em primeiro plano:

```bash
docker start myaac197-test-db
cd /home/jcsr/projects/tibia/myaac-1.9.7
php -S 127.0.0.1:8081 -t /home/jcsr/projects/tibia/myaac-1.9.7
```

Encerre o servidor PHP com `Ctrl+C`. Para parar a instância PHP em segundo plano e o banco:

```bash
pkill -f '^php -S 127\.0\.0\.1:8081 -t /home/jcsr/projects/tibia/myaac-1.9.7$'
docker stop myaac197-test-db
```

`docker stop` preserva o banco no container. Não remova o container se quiser manter o schema local.

## Ajustes e compatibilidade

- O template administrativo gera o caminho relativo `template/style.css`. Em `/admin` sem barra final, o navegador procura `/template/style.css`. O symlink local `template -> admin/template` corrige esse caminho sem alterar arquivos do MyAAC; com barra final também funciona.
- O MyAAC 1.9.7 espera `monster/monsters.xml`, definições XML individuais em `npc/`, `spells/spells.xml`, `weapons/weapons.xml` e registros na tabela `towns`.
- O Canary em execução usa arquivos Lua para monstros, NPCs, magias e armas. `world/otservbr-monster.xml` e `world/otservbr-npc.xml` são manifestos de spawns, não as definições XML esperadas pelo MyAAC. Os arquivos compatíveis de monstros, NPCs, magias e armas não existem no container. A tabela `towns` está vazia no banco de schema-only. Não foram inventados XMLs nem copiados dados de jogadores; esses módulos permanecem incompatíveis.
- `items.xml` e os XMLs gerais de `/canary/data/XML` foram copiados para a instância MyAAC e são lidos pelo site. O cabeçalho agora mostra `OpenTibiaBR Canary`. MyAAC continua mostrando `Server Offline`, embora a porta TCP 7173 esteja acessível; o protocolo de status ainda não está validado.

## Validação local

- `/` e `/admin` responderam HTTP 200.
- CSS e JavaScript locais do site e do painel, incluindo `/template/style.css`, responderam HTTP 200.
- Links seguros de navegação do site e páginas principais do painel responderam HTTP 200.
- O instalador concluiu e criou `install/install.lock`. Os avisos de monstros, NPCs, magias, armas e cidades permanecem, conforme a incompatibilidade descrita acima.
- Os containers anteriores nas portas 8080 e 8088 continuam ativos e independentes. A verificação HTTP de GET /login em 8088 retornou 404, embora o container de login esteja ativo; essa rota não foi alterada nesta integração.

## Banco do Canary no MyAAC 1.9.7

- MyAAC local em http://localhost:8081 usa o schema tibia_local do Canary pelo socket Unix /var/run/mysqld/mysqld.sock.
- database_auto_migrate=false: não executar migrações/instalador do MyAAC contra tabelas do Canary. As 19 tabelas myaac_* do schema AAC foram adicionadas com CREATE TABLE IF NOT EXISTS; nenhuma tabela do jogo foi alterada nesta operação.
- O MySQL local está iniciado com skip-grant-tables; portanto não aplica autenticação nem grants. A configuração usa o acesso local já adotado pelo Canary (root via socket) e o site permanece vinculado a loopback para desenvolvimento. Não publicar esta instância nem considerar este arranjo uma conta MyAAC de privilégio mínimo.
- O banco antigo myaac197_dev e o quickstart MyAAC 2.x em :8080 foram preservados; a aplicação 1.9.7 em :8081 é a que foi apontada para o banco do jogo.

## Correção local do menu administrativo

- Em `admin/template/template.php`, a comparação do menu filho agora lê `$_SERVER['QUERY_STRING'] ?? ''`. Algumas requisições PHP (incluindo acesso ao painel sem query string) não definem essa chave; o fallback evita warning/exception e mantém os itens filhos inativos até uma rota `?p=...` corresponder.
- Verificação: `php -l admin/template/template.php` passou; teste CLI com `QUERY_STRING` ausente confirmou ausência de warning e nenhuma correspondência de sub-menu. Home e painel seguem respondendo HTTP 200 no endereço local.



## Ações de personagem no painel admin

A integração MyAAC para ações de personagem foi sincronizada após revisão do pacote pareado contrato/QA. Arquitetura, variáveis de ambiente, autorização por ação, limites e comandos de validação estão em `admin-character-actions-myAAC.md`; o contrato Canary está em `admin-character-actions-contract.md` e `admin-character-actions.sql`. O código usa uma conexão de fila independente e não altera diretamente estado persistido de jogadores. As ações ficam desabilitadas até o operador provisionar schema/procedure/view, credencial dedicada e ACL Canary, e habilitar exatamente um worker Canary. Nenhuma dessas etapas de integração foi executada aqui.

## Colunas adicionais para compatibilidade do MyAAC com o Canary

- Para abrir o editor de contas, foram acrescentadas somente colunas web ausentes: accounts.key (VARCHAR(64)), players.created (INT) e players.hide (TINYINT(1)), todas com valores padrao neutros. Nenhuma coluna existente foi removida ou renomeada.
- Confirmacao local: /admin/?p=accounts&id=1 renderizou o editor sem erro SQL; accounts.web_flags=3 na conta j@j.com.
