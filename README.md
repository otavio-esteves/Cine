# Cine

Aplicação de vídeo sob demanda em desenvolvimento. A CINE-001 instala a base Laravel e verifica o caminho Nginx, PHP-FPM e PostgreSQL. A página inicial apresenta o estado vazio do catálogo. [Plano de desenvolvimento](docs/Cine_Plano_de_Desenvolvimento_v1.1.md) · [Evidências da CINE-001](docs/cine-001.md)

## Instalação local

Use Git, Bash, `flock` e Docker com Compose. Referência verificada em Linux amd64 com Docker Engine 29.10.2 e Compose 5.8.1. Reserve ao menos 2 GiB livres para o build da aplicação e espaço adicional no armazenamento do Docker para a imagem de testes do Chromium. PHP, Composer, Node e Chromium são instalados nos estágios de build.

```bash
bash scripts/bootstrap.sh
docker compose ps
bash scripts/test-integrated.sh
```

Acesse [http://127.0.0.1:8090](http://127.0.0.1:8090). Se a porta estiver ocupada, ajuste `CINE_PORT` e `APP_URL` no `.env` local. O bootstrap cria esse arquivo quando necessário, aguarda o banco e o Redis, executa migrações pendentes, semeia o marcador sintético e valida a revisão através do Nginx. Guarde a chave junto dos dados locais. Se o script detectar um banco inicializado sem chave, recupere a original antes de prosseguir.

Para atualizar, execute o bootstrap novamente. Ele reaproveita os volumes e a chave. Use `docker compose logs --tail=80 app web worker scheduler db redis` para diagnóstico e `docker compose stop` para pausar o ambiente.

Para editar o CSS com Vite, rode `CINE_UID=$(id -u) CINE_GID=$(id -g) docker compose --profile dev up --build assets`. Encerre o perfil Vite antes da suíte integrada, que verifica os arquivos produzidos pelo build. Alterações no Laravel são aplicadas executando o bootstrap novamente.

## Verificação integrada

Os testes PHP executam contra o PostgreSQL descartável do perfil `test`, que usa outra rede e um volume temporário. A regressão HTTP usa a URL explícita `http://web:8080` na rede do Compose. A sonda local verifica a revisão incorporada ao build e um valor lido do PostgreSQL. O Chromium verifica a página Blade e o CSS do Vite.

```bash
bash scripts/check-package.sh
bash scripts/prove-foundation.sh
```

O segundo comando cria seu próprio projeto efêmero, repete a instalação com uma sentinela persistida, pausa o PHP-FPM para comprovar a falha da sonda, volta a iniciá-lo e remove os recursos descartáveis ao terminar.

## Protótipo histórico e inventário

O protótipo está preservado em `1d8e9e53948234285c36dba0a474981ac51f54c1`. Execute a referência em um worktree isolado com Node e siga o README daquela revisão.

```bash
git worktree add --detach ../cine-prototipo 1d8e9e53948234285c36dba0a474981ac51f54c1
(cd ../cine-prototipo && npm ci && npx playwright install chromium && npm test)
node scripts/inventory.mjs ../cine-prototipo
```

O inventário detalhado fica em `.local/inventory/`. A evidência compartilhável contém as contagens e o relatório de exclusões. As alegações de licença vêm da revisão histórica e aguardam confirmação editorial.

## Composição de produção

A configuração usa imagens da aplicação e do Nginx por digest, PostgreSQL e Redis gerenciados e uma porta de origem local para o proxy. Forneça `CINE_APP_REPOSITORY`, `CINE_WEB_REPOSITORY`, `CINE_APP_DIGEST` e `CINE_WEB_DIGEST` sem o prefixo `sha256:` nos campos de digest. Configure `CINE_PUBLIC_URL`, `APP_KEY`, `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`, `REDIS_HOST` sem esquema, `REDIS_PORT` e `REDIS_PASSWORD` pela configuração protegida do ambiente. O PostgreSQL verifica o certificado com a cadeia de CAs do sistema. O Redis conecta por TLS. O ingresso, o ciclo de migração e o release serão verificados em homologação.

```bash
docker compose --env-file /caminho/protegido/cine.env \
  -f compose.yaml -f compose.production.yaml config --quiet
```
