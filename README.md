# Cine

Aplicação de vídeo sob demanda em desenvolvimento. O Cine inclui catálogo, busca, lista local, painel editorial e reprodução HLS. O perfil de auditoria usa mídia sintética e a configuração de produção aceita um gateway HTTPS. O catálogo começa vazio e exibe obras publicadas com mídia disponível. A equipe editorial confere as autorizações e acompanha os vencimentos fora do sistema, conforme o [procedimento de publicação](docs/operacao-local.md#controle-editorial-de-exibição). [Plano de desenvolvimento](docs/Cine_Plano_de_Desenvolvimento_v1.1.md) · [Auditorias por marco](docs/auditoria-m1-m4.md) · [Evidências da CINE-001](docs/cine-001.md)

## Instalação local

Use Git, Bash, `flock`, `tar` e Docker com Compose. Referência verificada em Linux amd64 com Docker Engine 29.10.2 e Compose 5.8.1. Reserve ao menos 2 GiB livres para o build da aplicação e espaço adicional no armazenamento do Docker para a imagem de testes do Chromium. PHP, Composer, Node e Chromium são instalados nos estágios de build.

```bash
bash scripts/bootstrap.sh
docker compose ps
bash scripts/test-integrated.sh
```

Acesse [http://127.0.0.1:8090](http://127.0.0.1:8090). Se a porta estiver ocupada, ajuste `CINE_PORT` e `APP_URL` no `.env` local. O bootstrap cria esse arquivo quando necessário, aguarda o banco e o Redis, executa migrações pendentes, semeia o marcador sintético e valida a revisão através do Nginx. Guarde a chave junto dos dados locais. Se o script detectar um banco inicializado sem chave, recupere a original antes de prosseguir.

Para atualizar, execute o bootstrap novamente. Ele reaproveita os volumes e a chave. Use `docker compose logs --tail=80 app web worker scheduler db redis` para diagnóstico e `docker compose stop` para pausar o ambiente.

Com o checkout limpo, o bootstrap cria o contexto de build a partir dos arquivos versionados do commit e grava seu SHA nas imagens. Durante o desenvolvimento, alterações locais entram no build com a identificação `local-unverified`.

Para editar o CSS com Vite, rode `CINE_UID=$(id -u) CINE_GID=$(id -g) docker compose --profile dev up --build assets`. Encerre o perfil Vite antes da suíte integrada, que verifica os arquivos produzidos pelo build. Alterações no Laravel são aplicadas executando o bootstrap novamente.

## Verificação integrada

Os testes PHP executam contra o PostgreSQL descartável do perfil `test`, que usa outra rede e um volume temporário. A regressão HTTP usa a URL explícita `http://web:8080` na rede do Compose. A sonda local verifica a revisão incorporada ao build e um valor lido do PostgreSQL. O Chromium verifica a página Blade e o CSS do Vite. A verificação do pacote também confere se a aplicação, o worker e o agendador usam a mesma imagem.

```bash
bash scripts/check-package.sh
bash scripts/prove-foundation.sh
```

O segundo comando requer um checkout limpo e cria seu próprio projeto efêmero. A prova repete a instalação com uma sentinela persistida, pausa o PHP-FPM para comprovar a falha da sonda e volta a iniciá-lo. Ao final, remove os contêineres, redes e volumes descartáveis.

Execute `bash scripts/audit-local.sh` para verificar catálogo, painel, mídia sintética, retirada, TLS, carga curta e recuperação. Consulte o [guia de homologação local](docs/operacao-local.md) e as [evidências por marco](docs/auditoria-m1-m4.md).

O [relatório de consolidação técnica](docs/consolidacao-tecnica.md) registra os achados, os ensaios desta intervenção e as condições para homologação em produção.

## Protótipo histórico e inventário

O HTML, o JavaScript e os arquivos que o protótipo usa estão em [`references/prototipo`](references/prototipo/). Os testes servem essa pasta em loopback, separada da aplicação Laravel. Com Node e Chromium instalados, execute `npm test` para verificar a cópia atual.

A revisão `1d8e9e53948234285c36dba0a474981ac51f54c1` permanece como referência para reconciliação. Execute o inventário em um worktree limpo.

```bash
git worktree add --detach ../cine-prototipo 1d8e9e53948234285c36dba0a474981ac51f54c1
(cd ../cine-prototipo && npm ci && npx playwright install chromium && npm test)
node scripts/inventory.mjs ../cine-prototipo
```

O inventário detalhado fica em `.local/inventory/`. A evidência compartilhável contém as contagens e o relatório de exclusões. O inventário registra separadamente as alegações históricas de vídeo, legenda e arte. As artes dos curtas e o clipe de destaque de Spring aguardam evidência própria. Use a revisão histórica em ambiente restrito enquanto o acervo aguarda confirmação editorial.

## Composição de produção

A configuração usa imagens da aplicação e do Nginx por digest, PostgreSQL e Redis gerenciados e uma porta de origem local para o proxy. Forneça `CINE_APP_REPOSITORY`, `CINE_WEB_REPOSITORY`, `CINE_APP_DIGEST` e `CINE_WEB_DIGEST` sem o prefixo `sha256:` nos campos de digest. Configure `CINE_PUBLIC_URL` com a URL pública HTTPS e preencha `APP_KEY`, `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`, `REDIS_HOST` sem esquema, `REDIS_PORT` e `REDIS_PASSWORD` pela configuração protegida do ambiente. O PostgreSQL verifica o certificado com a cadeia de CAs do sistema. O Redis conecta por TLS.

Configure `CINE_WORK_DB_USERNAME` e `CINE_WORK_DB_PASSWORD` para o processo de fila e o agendador. Use uma conta proprietária separada com `CINE_MIGRATION_DB_USERNAME` e `CINE_MIGRATION_DB_PASSWORD` no serviço pontual `migrate`. [Permissões e homologação da borda](docs/seguranca-implantacao.md)

Use `docker compose exec worker php artisan cine:queue-health` com os mesmos arquivos Compose da implantação para coletar contagens da fila, falhas registradas e atraso na reconciliação. Aplique a migração de tarefas com falha e as permissões de execução antes de promover essa versão. [Monitoramento e recuperação](docs/seguranca-implantacao.md#disponibilidade-e-diagnóstico-de-incidentes)

O proxy deve encaminhar o `Host` público e sobrescrever `X-Forwarded-Proto` e `X-Forwarded-For` com o esquema e o IP de cliente verificados pela borda. Informe em `CINE_TRUSTED_PROXIES` os IPs de origem que o Nginx do Cine registra ao receber conexões do proxy, separados por vírgula. A origem vista pelo Nginx pode ser o gateway da rede Docker. Restrinja a porta de origem ao caminho aprovado. O Vite usa `CINE_PUBLIC_URL` para os arquivos compilados. Valide o ingresso, o ciclo de migração e o release em homologação.

Para habilitar vídeo, configure `CINE_VOD_ENABLED=true`, `CINE_VOD_GATEWAY_URL` com a origem HTTPS do serviço, `CINE_VOD_GATEWAY_IPS` com os IPs do chamador na rota interna e `CINE_VOD_KEY` e `CINE_VOD_EVENT_KEY` com chaves distintas de pelo menos 32 caracteres. Configure `CINE_VOD_UPLOAD_MAX_BYTES` conforme o limite aplicado pelo gateway. A borda encaminha `/vod/play/` e `/vod/upload/` ao gateway e mantém `/webhooks/media/gateway` na aplicação. A autorização por segmento usa o canal privado. [Contrato do gateway e recuperação](docs/operacao-local.md#contrato-do-gateway-de-produção)

```bash
docker compose --env-file /caminho/protegido/cine.env \
  -f compose.yaml -f compose.production.yaml config --quiet
```
