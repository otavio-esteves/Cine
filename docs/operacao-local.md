# Homologação local do Cine

Execute `bash scripts/audit-local.sh` a partir de uma cópia do repositório. São necessários Docker com Compose, Bash, OpenSSL, GnuPG, Git e tar. Reserve espaço para o PostgreSQL, Chromium e o provedor de mídia local. A execução cria um projeto Compose aleatório, gera chaves e certificados temporários e remove os contêineres, volumes e arquivos do ensaio ao terminar.

## Cobertura

1. Inicializa Laravel, PHP-FPM, Nginx, PostgreSQL e Redis. Passa pela imagem de execução com acervo vazio e por um banco PostgreSQL separado para as suítes PHP.
2. Carrega somente exemplos sintéticos no projeto de auditoria. Verifica o catálogo no Chromium.
3. Cria mídia a partir de barras e áudio sintéticos. Exercita upload privado de MP4 e MKV, processamento, HLS, WebVTT, autorização, sessão anterior e retirada no provedor local.
4. Restaura uma cópia criptografada com GnuPG em um banco separado, reaplica as decisões duas vezes e verifica a obra retirada. Recria o provedor descartável, reconstrói HLS dos originais recuperados e reproduz o episódio de controle com legenda no Chromium.
5. Remove a porta de origem e verifica o catálogo pelo proxy TLS na rede de entrada. O ensaio usa 50 requisições com cinco clientes simultâneos e mede p95. Procura a rota de busca nos logs e confirma que a consulta usada no ensaio ficou fora do registro.
6. Pausa o worker e o agendador, troca as imagens dos quatro serviços e confere as revisões durante a reversão e no retorno. Informe a versão anterior com `CINE_ROLLBACK_REVISION` quando a entrega abranger vários commits. Sem essa configuração, o ensaio usa o primeiro pai do commit auditado ou o HEAD como referência para alterações ainda locais.

## Sessões e primeira conta

No ambiente local normal, use `docker compose exec app php artisan cine:admin "Nome" usuario@dominio`. O comando solicita a senha em terminal e funciona enquanto o banco estiver sem contas. Entre em `/login`, confirme a senha e ative o aplicativo autenticador em `/admin/security`. A confirmação encerra as sessões anteriores. Entre novamente com o segundo fator para usar o painel. Com SMTP, a gestão envia convites individuais de 24 horas diretamente ao destinatário e pode revogar convites pendentes. A migração expira os convites manuais anteriores.

O padrão `CINE_EMAIL_CODE_LOGIN_REQUIRED=false` permite entrar na conta sem código por e-mail. Para acessar o painel editorial nesse modo, configure um aplicativo autenticador em **Segurança**.

Para testar códigos por e-mail no login, defina `CINE_EMAIL_CODE_LOGIN_REQUIRED=true`, inclua `-f compose.mail.yaml` no Compose local e inicie os serviços `app` e `mail`. Use **Segurança → Enviar código por e-mail** e abra a caixa de teste em `http://127.0.0.1:8025`. O Mailpit captura as mensagens no próprio ambiente.

Para entrega real, configure `MAIL_MAILER=smtp`, `MAIL_URL` com a conexão SMTP protegida por TLS e `MAIL_FROM_ADDRESS` com o remetente autorizado pelo provedor. Use `CINE_EMAIL_CODE_ENABLED=true` e `CINE_EMAIL_CODE_LOGIN_REQUIRED=true` para oferecer códigos por e-mail no login. O painel editorial exige uma sessão verificada por código de e-mail ou aplicativo autenticador e confere o papel da conta para cada operação. Para contas editoriais que entram com código por e-mail, o destino padrão após a confirmação é o painel. O código de e-mail vale por cinco minutos, permite até cinco tentativas e é invalidado assim que usado. A etapa do autenticador no login também expira em cinco minutos e é invalidada quando muda a versão da sessão da conta.

A troca de e-mail requer SMTP. Em **Conta → Dados do perfil**, informe a senha atual e um código novo do aplicativo autenticador, se configurado. O Cine avisa o endereço atual e envia um código ao proposto. Contas sem aplicativo autenticador também confirmam o código enviado ao endereço atual. A confirmação altera o login, preserva o segundo fator já cadastrado e encerra as outras sessões.

## Recuperação e promoção

Faça backup do PostgreSQL em armazenamento separado e proteja as chaves de restauração. Guarde a exportação completa de `php artisan cine:access-decisions` criptografada em armazenamento independente. Na troca de ambiente, suspenda as mudanças editoriais e de identidade na origem antes de gerar a exportação final. O comando lê um único snapshot do histórico.

Restaure em banco isolado, execute as migrações compatíveis e aplique o arquivo com `CINE_RESTORE_MODE=true php artisan cine:restore-decisions <arquivo>`. A reaplicação compara os eventos com os que estão de fato no backup, inclusive quando transações concorrentes confirmam IDs em outra ordem. Recursos alterados depois da cópia ficam bloqueados para revisão. Mantenha o agendador e a entrada de eventos suspensos durante a restauração. O processo descarta agendamentos da cópia, expira convites pendentes e exige novo cadastro de MFA nas contas afetadas por mudanças de segundo fator. Uma legenda substituída depois da cópia fica indisponível até o reenvio da faixa revisada. Gere a exportação com a versão atual, que inclui os eventos de envio de legendas. Se só existir uma exportação antiga, confira as faixas contra os originais antes de reabrir o catálogo. Depois da recuperação, confirme novamente as publicações pendentes no painel. Invalide sessões, cache e autorizações temporárias antes de disponibilizar o ambiente recuperado.

Se a reaplicação deixar o banco isolado sem uma conta de identidade ativa, execute `CINE_RESTORE_MODE=true php artisan cine:recover-identity <email-no-backup>` no console autorizado. O comando pede a nova senha em terminal e registra a recuperação. Confirme previamente a identidade do operador. Se o endereço válido tiver mudado desde a cópia, informe o endereço conferido com `--new-email`. Cadastre um autenticador, teste o painel e conclua a revisão das contas antes de promover o banco.

Uma exportação inclui decisões reaplicadas em recuperações anteriores. Se o banco contiver recibos de uma versão que registrava apenas o ID, reaplique os arquivos originais de decisões antes da primeira exportação nessa versão. Preserve esses arquivos junto do histórico independente de acesso.

A exportação atual também inclui as retiradas e exclusões feitas no painel de armazenamento. Na recuperação, as versões afetadas ficam indisponíveis para publicação. Se o arquivo de decisões foi gerado por uma versão anterior a essa inclusão, gere uma nova exportação na origem ou confira o inventário do provedor antes de liberar a cópia recuperada.

Antes de iniciar o PHP-FPM, o contêiner gera os caches de configuração, rotas e templates Blade nos volumes temporários privados. Recrie o contêiner ao mudar a configuração. No ambiente local, cada processo do PHP-FPM pode manter uma conexão de leitura com o PostgreSQL. Escritas e transações usam outra conexão. Considere esses dois grupos ao dimensionar o limite de conexões. Alinhe as imagens de app, worker e scheduler e valide com `bash scripts/check-package.sh` no perfil local. Para uma entrega, registre os dois digests OCI da mesma revisão, prepare e teste as migrações, valide a configuração efetiva do Compose e ensaie a implantação em homologação. Preserve o par de digests imediatamente anterior com esquema compatível para reverter app, worker, scheduler e web juntos. A identidade TLS do ensaio e as chaves do provedor local são descartáveis.


O VOD local serve à homologação com mídia sintética. A seleção e a operação do fornecedor, custos externos, dispositivos físicos, CDN, testes de escala, plano de retenção e restauração entre hosts continuam fora da rodada local.

## Controle editorial de exibição

O fluxo simplificado substitui a aprovação de direitos descrita no plano original. O Cine verifica a disponibilidade técnica, o papel de quem publica e as retiradas. A equipe editorial controla os prazos fora da aplicação. Não há bloqueio automático por data de licença ou território.

1. Antes de usar **Salvar e Publicar**, confira a versão do vídeo, da arte e das legendas, a autorização, os territórios e as datas. Guarde os comprovantes em local restrito e registre a referência interna em Observações. Para revisão técnica manual, faça o envio com uma conta de editor e só publique após a conferência.
2. Registre o vencimento e o responsável no calendário operacional. Se a exibição depender de restrição territorial, confirme que o fornecedor aplica essa restrição antes de publicar.
3. Antes do vencimento ou ao receber uma revogação, retire a obra, o episódio ou a legenda. Cancele os envios ainda agendados, verifique a indisponibilidade na ficha pública e registre a conferência.
4. Em instalações anteriores à remoção do fluxo de direitos, preserve uma cópia do banco e exporte o histórico e os prazos antes de migrar. A migração de 18/12 remove esses dados.

## Ficha da obra

No card **Obras**, digite parte do título ou slug, inclusive sem acentos. A lista é filtrada ao digitar e inclui rascunhos e obras retiradas. Para buscar imediatamente, pressione Enter ou clique na lupa. Limpe o campo para ver todas as obras. Use **Nova obra** (+) no canto superior direito para criar uma ficha.

Escolha as categorias na ficha, anexe a capa em PNG, JPEG ou WebP de até 768 KiB e o vídeo em MP4 ou MKV. Clique em **Salvar e Publicar**. O PostgreSQL guarda a capa e seu SHA-256. A ficha acompanha o processamento da primeira faixa de vídeo e da primeira faixa de áudio, quando presente, para reprodução em HLS.

Para usar um player externo, configure `CINE_EMBED_HOSTS` com os domínios HTTPS dos provedores, separados por vírgula, e recrie os contêineres da aplicação. Na ficha, abra **Link do player externo** e cole a URL do `src` do iframe. Em uma série, selecione o episódio. O provedor precisa permitir a incorporação pelo domínio do Cine. O player externo controla a qualidade, as legendas e o progresso. Retirar a publicação remove o acesso pelo catálogo do Cine.

Com `compose.vod-large.yaml`, o VOD local aceita até 20 GiB por arquivo em partes de 8 MiB. Defina `CINE_VOD_UPLOAD_MAX_BYTES` para ajustar o limite em bytes. O provedor verifica o espaço livre para guardar o original e gerar a versão de reprodução antes de aceitar o envio.

O provedor comunica que o vídeo está pronto assim que termina a versão principal. A qualidade leve é gerada depois, enquanto o provedor já pode receber o próximo arquivo. A geração das versões de vídeo segue uma por vez para respeitar os recursos do ambiente local. No perfil com armazenamento persistente, o provedor retoma as conversões interrompidas ao iniciar. A retomada exige que o original esteja disponível. Partes ainda incompletas não entram em conversão.

Para liberar **Deletar original** no VOD persistente, mantenha uma cópia em armazenamento independente, com o caminho `<uuid-da-versão>/source.mp4` ou `<uuid-da-versão>/source.mkv` a partir da raiz do backup. Configure `CINE_VOD_BACKUP_DIR` e acrescente `-f compose.vod-backup.yaml` depois do perfil persistente ao recriar o provedor. Esse arquivo monta a cópia em modo somente leitura. O provedor exige um sistema de arquivos diferente do volume ativo. Mantenha o backup fora do host e proteja as cópias contra alteração ou remoção.

Com a mesma composição, execute `docker compose exec -T vod python3 service.py verify-backup <uuid-da-versão>`. A conferência compara o SHA-256 da cópia com o do vídeo processado. No painel, a opção aparece após a atualização do inventário. O provedor verifica novamente a identidade da cópia e confere o manifesto, as variantes e os arquivos de reprodução antes de apagar o original local. Repita a conferência se mover ou substituir o arquivo no backup.

Para recuperar a versão em volume vazio, forneça a cópia do original pela entrada padrão de `docker compose exec -T vod python3 service.py restore-original <uuid-da-versão> <sha256-processado>`. Use o SHA-256 registrado para a versão e valide a reprodução e a legenda antes de promover o banco restaurado.

Cada episódio pode ter um agendamento. Um novo pedido para o mesmo episódio substitui o anterior. Troque a capa depois que os agendamentos da série terminarem. Salvar alterações compartilhadas sem publicar invalida os agendamentos anteriores. **Cancelar envio** interrompe o acompanhamento e a publicação da versão no Cine. O provedor pode terminar um trabalho já iniciado. Para recomeçar, anexe o arquivo novamente. Reservas sem pedido de autorização expiram após 24 horas com o reconciliador ativo.

Se o vídeo ainda estiver em processamento, a publicação ocorre automaticamente quando ele estiver pronto e a ficha reunir os requisitos. A rota `/art/{version}` entrega a capa selecionada com `Cache-Control: private, no-store`. **Remover publicação** bloqueia novas entregas de mídia e preserva a ficha para edição e republicação.

A ficha pública, **Curtas** e **Cinne TV** usam a duração da versão ativa quando o provedor informa esse valor. A duração editorial continua disponível para filmes com player externo e versões sem medição do provedor. Depois da atualização, execute `docker compose exec app php artisan cine:backfill-video-durations` com a mesma composição usada pelo Cine para preencher as durações das versões prontas.

O **Cinne TV** inclui filmes e episódios públicos com vídeo HLS disponível. A programação segue a ordem dos títulos e, dentro de cada série, a ordem das temporadas e dos episódios. Uma nova publicação passa a fazer parte do ciclo automaticamente quando a versão de vídeo está pronta e tem duração maior que zero.

**Deletar obra** exige os papéis de editor e publicador. Ao confirmar, a ficha e os dados associados, incluindo episódios, capas, legendas e agendamentos, são apagados do Cine. A decisão fica no histórico de auditoria e é reaplicada na recuperação de uma cópia anterior. Os arquivos de vídeo permanecem no provedor e seguem a política de retenção dele.

Na ficha, abra **Legendas em português**, confira o episódio e o nome do arquivo e envie o WebVTT de até 256 KiB com a origem. O editor pode substituir a faixa e o publicador pode retirá-la. A retirada é definitiva para essa versão do vídeo. O player renova a autorização da legenda ao ativá-la após uma pausa longa. O Cine armazena as legendas junto com o catálogo e entrega a faixa em `/captions/{version}/pt-BR.vtt` com assinatura temporária. Omita a consulta desse caminho dos logs da borda. A retirada da faixa ou do vídeo bloqueia novas entregas.

## Contrato do gateway de produção

O serviço de mídia recebe as rotas `/vod/play/` e `/vod/upload/` pela borda do mesmo domínio público. Remova cookies e credenciais de sessão antes do encaminhamento. Preserve os caminhos relativos das variantes e dos segmentos HLS, omita as URLs assinadas dos logs e impeça cache compartilhado. A origem `CINE_VOD_GATEWAY_URL` fornece `GET /internal/status/{version}` por HTTPS. Aceite `Authorization: Bearer` com `CINE_VOD_KEY` e retorne JSON com `state` em `waiting`, `processing`, `processed` ou `failed`. O estado `processed` deve incluir `sha256` do original e pode incluir `duration_seconds`, a duração reproduzível em segundos inteiros de 1 a 86.400. Quando o processamento puder ser medido, `processing` pode incluir `progress` como inteiro de 0 a 99.

- Para upload, aceite `PUT /vod/upload/{version}/{expiração}/{assinatura}` somente para a versão identificada, com `Content-Type` igual a `video/mp4` para MP4 ou `video/x-matroska` para MKV. Aplique o limite de tamanho configurado, mantenha o original privado e processe ambos os formatos para HLS. Use segundos Unix para a expiração e `HMAC-SHA256` hexadecimal da mensagem `upload|{version}|{expiração}`, com `CINE_VOD_KEY`.
- Para reprodução, aceite `GET /vod/play/{version}/{expiração}/{assinatura}/{arquivo}` apenas para os manifestos e segmentos HLS autorizados. A assinatura usa a mensagem `play|{version}|{expiração}`. Antes de entregar cada arquivo, consulte `GET /__cine/vod/allowed/{version}` na origem do Cine com o mesmo Bearer. Exija HTTP 204 e bloqueie a entrega em caso de erro, expiração ou indisponibilidade. Preserve a consulta mesmo ao usar cache interno.
- Envie `POST /webhooks/media/gateway` ao Cine com JSON `id`, `version` e `environment` igual a `production`. Em `X-Cine-Timestamp`, inclua segundos Unix. Em `X-Cine-Signature`, use HMAC-SHA256 hexadecimal da concatenação `timestamp.corpo`, com `CINE_VOD_EVENT_KEY`. O Cine também consulta o estado para recuperar notificações perdidas.

O `compose.production.yaml` configura a aplicação para esse contrato. O gateway de produção é externo ao Cine. Configure `CINE_VOD_GATEWAY_IPS` com os endereços explícitos do gateway no caminho privado de autorização. Em homologação com a integração escolhida, use uma obra de teste e confirme upload, reprodução e legenda. Aqueça o cache do gateway, retire a obra e verifique a recusa de um segmento com uma autorização que ainda esteja dentro da validade. Registre o tempo até a primeira recusa e confira o bloqueio quando o gateway perde acesso à origem de autorização. O callback confirma o evento depois de persistir, a fila processa a versão correspondente e o agendador recupera eventos pendentes caso a fila fique indisponível. [Controles da borda](seguranca-implantacao.md)

## Perfil de carga

Para medir a autorização PostgreSQL em um projeto de teste com a suíte encerrada, execute o comando abaixo a partir da raiz. Use o mesmo arquivo de ambiente e nome de projeto da instalação de teste. O script cria 2.500 obras sintéticas em uma transação desfeita no encerramento, aquece cada fluxo com 20 chamadas, mede 200 chamadas sequenciais por caso e imprime os planos com buffers. A medição abrange PHP e PostgreSQL na rede Compose.

```bash
docker compose --profile test run --rm --no-deps -T \
  -v "$PWD/scripts/benchmark-playback.php:/tmp/benchmark-playback.php:ro" \
  php-test php /tmp/benchmark-playback.php
```

Para uma comparação intercalada, monte também um arquivo PHP de referência e passe o caminho como argumento depois de `/tmp/benchmark-playback.php`. O arquivo deve retornar uma função que receba o ID da versão e o `Catalog` e devolva a versão consultada. O ensaio alterna a primeira implementação de cada par sobre os mesmos dados e a mesma conexão.

O PHP-FPM inicia cinco processos e admite oito por padrão. Em homologação, ajuste `CINE_FPM_MAX_CHILDREN` a partir de cinco conforme memória disponível por processo, fila e CPU. O ensaio mantém a meta de p95 de 500 ms para 50 requisições HTTPS com cinco clientes simultâneos. Execute medições repetidas em host dedicado para caracterizar o desempenho do ambiente de produção.

## Importação de fichas legadas

Prepare um JSON com uma lista de objetos contendo `legacy_id`, `slug`, `name`, `type` (`film` ou `series`), `year` e, opcionalmente, `synopsis`. Monte o arquivo somente no contêiner usado pela importação. `php artisan cine:import-catalog /caminho/fichas.json` simula a importação. Após conferir os conflitos mostrados, `--apply` cria os rascunhos por ID legado. Complete a ficha, envie os arquivos e publique pelo painel editorial.

## Importação do TMDB

Guarde o **API Read Access Token** do TMDB em `.local/tmdb-token` com permissões `600`. Passe o arquivo pela entrada padrão do contêiner para evitar colocar a credencial nos argumentos ou no ambiente do serviço.

~~~bash
docker compose run --rm --no-deps -T app php artisan cine:import-tmdb --films=100 --series=100 --apply < .local/tmdb-token
~~~

O comando usa a ordem de popularidade do TMDB, busca as fichas em `pt-BR` e anexa a capa. As temporadas regulares ficam prontas para receber os vídeos de cada episódio. As obras e os episódios ficam em rascunho até o envio e a publicação pelo painel. Omitir `--apply` simula a seleção. Repetir a execução após uma interrupção preserva as fichas já cadastradas.

A importação guarda o caminho da imagem de cada episódio quando ele existe no TMDB. Para preencher as miniaturas das séries já cadastradas, execute o comando abaixo após a migração. Use `--slug=nome-da-serie` para atualizar uma série específica.

~~~bash
docker compose run --rm --no-deps -T app php artisan cine:backfill-episode-stills < .local/tmdb-token
~~~

Use `--curated` para trazer a quantidade indicada de obras novas com nota mínima de 7,5 no TMDB, em ordem de popularidade. A seleção exige pelo menos 1.500 votos por filme e 750 por série.

Os créditos aparecem em **Fontes e licenças**. O uso comercial depende do licenciamento do TMDB. Os termos do serviço limitam a seis meses o armazenamento em cache dos dados obtidos pela API. Consulte os [termos de uso da API](https://www.themoviedb.org/api-terms-of-use).

Para testar a navegação com as fichas do TMDB, defina `CINE_CATALOG_PREVIEW=true` no ambiente local e recrie o contêiner da aplicação. A prévia mostra no localhost as obras com uma capa selecionada e as temporadas disponíveis. Os botões de reprodução continuam vinculados aos vídeos publicados.

Se estiver usando um Quick Tunnel para compartilhar a prévia, defina `CINE_CATALOG_PREVIEW_HOST` com o hostname do túnel, sem protocolo ou caminho. A configuração vale só para a instância local.
