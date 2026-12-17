# Homologação local do Cine

Execute `bash scripts/audit-local.sh` a partir de uma cópia do repositório. São necessários Docker com Compose, Bash, OpenSSL, GnuPG, Git e tar. Reserve espaço para o PostgreSQL, Chromium e o provedor de mídia local. A execução cria um projeto Compose aleatório, gera chaves e certificados temporários e remove os contêineres, volumes e arquivos do ensaio ao terminar.

## Cobertura

1. Inicializa Laravel, PHP-FPM, Nginx, PostgreSQL e Redis. Passa pela imagem de execução com acervo vazio e por um banco PostgreSQL separado para as suítes PHP.
2. Carrega somente exemplos sintéticos no projeto de auditoria. Verifica o catálogo no Chromium.
3. Cria mídia a partir de barras e áudio sintéticos. Exercita HLS, WebVTT, upload privado, processamento, autorização, sessão anterior e revogação no provedor local.
4. Restaura uma cópia criptografada com GnuPG em um banco separado, reaplica as decisões de bloqueio e verifica a obra retirada e o episódio de controle. Ensaia duas reaplicações para confirmar idempotência.
5. Remove a porta de origem e verifica o catálogo pelo proxy TLS na rede de entrada. O ensaio usa 50 requisições com cinco clientes simultâneos e mede p95. Procura a rota de busca nos logs e confirma que a consulta usada no ensaio ficou fora do registro.

## Sessões e primeira conta

No ambiente local normal, use `docker compose exec app php artisan cine:admin "Nome" usuario@dominio`. O comando solicita a senha em terminal e funciona enquanto o banco estiver sem contas. Entre em `/login`, confirme a senha e ative o segundo fator em `/admin/security`. A conta inicial pode gerar convites individuais de 24 horas no painel de identidade e atribuir apenas os papéis necessários.

## Recuperação e promoção

Faça backup do PostgreSQL em armazenamento separado e proteja as chaves de restauração. Guarde a exportação completa de `php artisan cine:access-decisions` criptografada em armazenamento independente. Na troca de ambiente, suspenda as mudanças editoriais e de identidade na origem antes de gerar a exportação final. O comando lê um único snapshot do histórico.

Restaure em banco isolado, execute as migrações compatíveis e aplique o arquivo com `CINE_RESTORE_MODE=true php artisan cine:restore-decisions <arquivo>`. A reaplicação compara os eventos com os que estão de fato no backup, inclusive quando transações concorrentes confirmam IDs em outra ordem. Recursos alterados depois da cópia ficam bloqueados para revisão. O processo expira convites pendentes e exige novo cadastro de MFA nas contas afetadas por mudanças de segundo fator. Invalide sessões, cache e autorizações temporárias antes de disponibilizar o ambiente recuperado.

Para uma entrega, registre os dois digests OCI da mesma revisão, prepare e teste as migrações, valide a configuração efetiva do Compose e ensaie a implantação em homologação. Preserve o par de digests imediatamente anterior com esquema compatível para reversão. A identidade TLS do ensaio e as chaves do provedor local são descartáveis.

O VOD local serve à homologação com mídia sintética. A seleção e a operação do fornecedor, custos externos, dispositivos físicos, CDN, testes de escala, plano de retenção e restauração entre hosts continuam fora da rodada local.

## Arte editorial

Registre uma versão de arte enviando um PNG, JPEG ou WebP de até 768 KiB e informando a referência do original. O PostgreSQL guarda o arquivo com a versão e seu SHA-256. Após a revisão técnica, a aprovação dos direitos e a publicação, `/art/{version}` entrega somente a arte vigente e selecionada, com `Cache-Control: private, no-store`. Inclua essas imagens no backup do catálogo. Para artes cadastradas anteriormente como URL, envie o arquivo como nova versão e passe pelo fluxo de aprovação.

## Contrato do gateway de produção

O serviço de mídia recebe as rotas `/vod/play/` e `/vod/upload/` pela borda do mesmo domínio público. Remova cookies e credenciais de sessão antes do encaminhamento. Preserve os caminhos relativos das variantes e dos segmentos HLS, omita as URLs assinadas dos logs e impeça cache compartilhado. A origem `CINE_VOD_GATEWAY_URL` fornece `GET /internal/status/{version}` por HTTPS. Aceite `Authorization: Bearer` com `CINE_VOD_KEY` e retorne JSON com `state` em `waiting`, `processing`, `processed` ou `failed`. O estado `processed` deve incluir `sha256` do original.

- Para upload, aceite `PUT /vod/upload/{version}/{expiração}/{assinatura}` somente para a versão identificada, com corpo `video/mp4` e o limite de tamanho configurado. Mantenha o original privado. Use segundos Unix para a expiração e `HMAC-SHA256` hexadecimal da mensagem `upload|{version}|{expiração}`, com `CINE_VOD_KEY`.
- Para reprodução, aceite `GET /vod/play/{version}/{expiração}/{assinatura}/{arquivo}` apenas para os derivados autorizados. A assinatura usa a mensagem `play|{version}|{expiração}`. Antes de entregar cada manifesto, segmento ou legenda, consulte `GET /__cine/vod/allowed/{version}` na origem do Cine com o mesmo Bearer. Exija HTTP 204 e falhe com a entrega bloqueada em caso de erro, expiração ou indisponibilidade. Preserve a consulta mesmo ao usar cache interno.
- Envie `POST /webhooks/media/gateway` ao Cine com JSON `id`, `version` e `environment` igual a `production`. Em `X-Cine-Timestamp`, inclua segundos Unix. Em `X-Cine-Signature`, use HMAC-SHA256 hexadecimal da concatenação `timestamp.corpo`, com `CINE_VOD_EVENT_KEY`. O Cine também consulta o estado para recuperar notificações perdidas.

O `compose.production.yaml` configura a aplicação para esse contrato. O gateway é um serviço externo e a borda precisa encaminhar o tráfego segundo as rotas acima. Valide upload, HLS, WebVTT e retirada com a integração escolhida antes de liberar usuários.

## Importação de fichas legadas

Prepare um JSON com uma lista de objetos contendo `legacy_id`, `slug`, `name`, `type` (`film` ou `series`), `year` e, opcionalmente, `synopsis`. Monte o arquivo somente no contêiner usado pela importação. `php artisan cine:import-catalog /caminho/fichas.json` simula a importação. Após conferir os conflitos mostrados, `--apply` cria os rascunhos por ID legado. Créditos, versões de mídia, direitos e publicação passam pela revisão editorial.
