# Auditoria técnica do Cine · 18/12/2026

**Recomendação — adiar a implantação em produção.** A meta de latência falhou em três de quatro rodadas. O risco principal é a publicação automática de um rascunho desatualizado após restauração. Também há perda silenciosa de agendamentos e uma falha no ESLint que interrompe a integração contínua.

A análise inclui a árvore de trabalho sobre `98f3820`, com 32 arquivos modificados e 10 novos antes deste relatório. O build recebeu a identificação `local-unverified`. Os testes usaram Docker Compose em projeto descartável, PostgreSQL separado, mídia sintética e Chromium. A revisão abrangeu catálogo, contas, painel editorial, ingestão, player, recuperação e empacotamento.

## Achados prioritários

### 1. Alta · A recuperação pode publicar um rascunho que a origem manteve privado

**Reproduzido em PostgreSQL com provedor simulado.** Agendei um filme em rascunho e solicitei o envio. Depois do ponto de cópia, salvei uma alteração sem publicar. A nova revisão invalidou o agendamento e a ficha pública respondeu HTTP 404 após o processamento. Simulei a restauração voltando ao ponto de cópia por transação, reapliquei as decisões exportadas e repeti a reconciliação com o mesmo resultado do provedor. A ficha passou a responder HTTP 200.

A [exportação](../app/Operations/RestoreDecisions.php#L11) omite `title.updated` e a [finalização da recuperação](../app/Operations/RestoreDecisions.php#L97) preserva a fila de publicações da cópia. A [reconciliação](../app/Editorial/Publication.php#L101) encontra a revisão antiga e aprova o pedido. O cenário exige um processamento pendente na cópia e um provedor que depois informe sucesso. A retirada explícita de uma obra é tratada separadamente.

**Correção e aceite.** Suspender os agendamentos restaurados até nova confirmação editorial, antes de ligar o agendador. Testar a reaplicação duas vezes seguida de um retorno tardio do provedor. O rascunho deve continuar indisponível.

### 2. Alta · O segundo episódio apaga o agendamento do primeiro

**Reproduzido com dois envios da mesma série.** As duas solicitações receberam “Publicação agendada”. Antes da reconciliação, havia apenas um agendamento. Os dois vídeos ficaram prontos, mas o primeiro episódio manteve a versão anterior e apenas o segundo mudou.

A [chave primária](../database/migrations/2026_12_18_020000_create_pending_publications_table.php#L12) é a obra inteira. [Salvar e publicar](../app/Editorial/Publication.php#L60) apaga o pedido anterior e cada [alteração da ficha](../app/Http/Controllers/EditorialController.php#L128) incrementa a revisão global.

**Correção e aceite.** Identificar o alvo por filme ou episódio e separar a revisão do episódio das alterações compartilhadas da série. Conservar a invalidação por retirada e por perda de permissão. Testar as duas ordens de conclusão. Se o produto admitir apenas um pedido por série, recusar o segundo com aviso explícito e preservar o primeiro.

### 3. Alta para entrega · A integração contínua para no ESLint

**Reproduzido com Node 24.** `npm run lint` saiu com código 1. O [teste de upload](../tests/integration/vod.test.mjs#L95) usa `Buffer.alloc` sem declarar `Buffer`. A [CI](../.github/workflows/ci.yml#L60) executa essa verificação antes do build e da suíte integrada.

**Correção e aceite.** Adicionar `import { Buffer } from 'node:buffer'` ao teste. Repetir o lint e a suíte no checkout que será entregue. As duas migrações novas, o componente de categorias e sete avatares estão fora do índice Git. Conferir a inclusão desses arquivos na entrega.

## Demais achados

| Prioridade | Evidência e impacto | Correção sugerida e como verificar |
|---|---|---|
| Média · Envio sem autorização | Interrompi o fluxo entre salvar a ficha e solicitar o endereço de envio. Após avançar o relógio em dois dias, salvar sem novo arquivo retornou outro agendamento com `ticketUrl` nulo. Não havia ingestão para [reconciliar](../app/Vod/Reconcile.php#L17). A [criação da ingestão](../app/Http/Controllers/VodController.php#L70) depende da segunda chamada. | Expirar reservas sem envio e oferecer retomada ou cancelamento na ficha. Recarregar a página antes da segunda chamada e confirmar que o operador consegue concluir ou descartar a reserva. |
| Média · Legenda antiga restaurada | Substituí a faixa de um vídeo já publicado após o ponto de cópia. Na restauração simulada, o endpoint voltou a servir o texto antigo com HTTP 200. A [gravação](../app/Http/Controllers/CaptionController.php#L44) substitui o conteúdo e registra `captions.submitted`. A [exportação](../app/Operations/RestoreDecisions.php#L11) só contempla a retirada da legenda. | Versionar as faixas ou sinalizar para revisão as alteradas após a cópia. Testar substituição e retirada separadamente. Uma correção posterior deve impedir o retorno automático da faixa obsoleta. |
| Média · Legenda ativada após expiração | Aos 121 segundos, o endpoint respondeu 403 para a URL antiga e 200 para a nova. Em teste separado no Chromium, simulei o 403 após uma pausa. O botão ficou ativo, sem texto, aviso ou renovação. [A faixa vence em 120 segundos](../app/Http/Controllers/VodController.php#L40) e o [botão](../resources/js/player.js#L262) apenas alterna o modo. | Renovar a autorização ao ativar uma faixa vencida. Tratar erro da faixa e manter o estado do botão coerente. Testar uma pausa superior a dois minutos e a retirada durante a pausa. |
| Média · Processamento interrompido no VOD local persistente | Iniciei o serviço com um estado sintético de conversão interrompida em 42%. Duas consultas mantiveram 42%. O [servidor](../docker/vod/service.py#L622) não retoma a tarefa ao iniciar. O [reconciliador](../app/Vod/Reconcile.php#L35) expira apenas `waiting`. | Detectar tarefas sem processo ativo ao iniciar e retomar a partir do original ou registrar falha recuperável. Validar com uma reinicialização durante a conversão no perfil de vídeos grandes. |
| Média · Numeração duplicada retorna erro interno | Repetir o número da temporada na obra ou do episódio na temporada resultou em HTTP 500. O [controlador](../app/Http/Controllers/EditorialController.php#L210) faz a inserção sem tratar as [restrições de unicidade](../database/migrations/2026_12_17_010000_create_catalog_tables.php#L50). | Validar número dentro da obra ou temporada e tratar conflitos concorrentes no banco. Preservar os dados preenchidos e retornar erro de campo ou conflito. |
| Média · Gestão de legendas ausente no painel | A revisão das [telas editoriais](../resources/views/admin/) e do JavaScript não encontrou controles para enviar ou retirar WebVTT. As [rotas](../routes/web.php#L90) existem e os testes usam chamadas diretas ou faixas pré-carregadas. | Exibir ações por versão e papel. Validar o ciclo completo pelo painel, inclusive substituição, reprodução e retirada. |
| Baixa · IDs legados incompatíveis | Importei um ID de 81 caracteres com sucesso. O link correspondente retornou 404 antes de chegar ao controlador. A [importação](../app/Editorial/LegacyImport.php#L27) admite 120 caracteres, a [rota](../routes/web.php#L31) aceita 80 e a [biblioteca](../resources/js/library.js#L2) aceita 100. | Definir um limite comum que preserve os IDs já importados. Testar os limites na importação, no redirecionamento e na transferência de favoritos. |

## Decisões e operação

- **Regras de publicação.** O [README](../README.md#L3) e os [requisitos RF-06 e RF-09](Cine_Plano_de_Desenvolvimento_v1.1.md#L24) descrevem revisão técnica e controle de vigência. A [migração de remoção](../database/migrations/2026_12_18_000000_remove_editorial_rights_workflow.php#L14) trata vencimentos já ocorridos, descarta datas futuras e remove parte do histórico. O [teste de fundação](../tests/Feature/FoundationTest.php#L47) confirma a remoção intencional. A [consulta pública](../app/Catalog/Catalog.php#L18) usa publicação, retirada e mídia pronta. Documentar quem controla os vencimentos e como se executa a retirada. Se o requisito continuar vigente no sistema, validar uma data futura e preservar os dados antes da migração.
- **Ambiente local.** Durante a inspeção, a aplicação e o agendador usavam a imagem `b0c884b95865`, enquanto o worker usava `818d499a83c1`. Todos estavam marcados como `local-unverified`. A diferença de imagem é observável, sem falha de fila comprovada. Alinhar os três serviços na próxima atualização e conferir seus IDs. Os serviços preexistentes foram preservados.

## Evidências de execução

| Verificação | Resultado observado |
|---|---|
| Aplicação PHP | 42 testes passaram, com 654 asserções. Pint aprovou 66 arquivos e PHPStan com Larastan não apontou erros. |
| Frontend | Passaram 9 testes do protótipo e 3 de destaques. O lint falhou no arquivo original e passou com a importação de `Buffer` aplicada somente em uma cópia temporária. |
| Dependências | `composer audit --locked` e `npm audit` não reportaram alertas nesta execução. |
| Pacote e configuração | O bootstrap e as migrações concluíram. A verificação dos arquivos públicos e seus hashes passou. A composição de produção foi validada com valores fictícios. `git diff --check` e a validação de sintaxe Bash passaram. |
| Integração | Passaram 3 testes HTTP, 2 de catálogo e 3 de vídeo. A reprodução começou em 2.986 ms e a primeira negativa após retirada foi observada em 487 ms. |
| Recuperação padrão | O ensaio com cópia criptografada levou 34 s. A obra retirada permaneceu indisponível e o episódio de controle reproduziu com legenda após reconstrução do HLS. |
| Diagnósticos adicionais | 8 casos PHP com 37 asserções confirmaram os comportamentos descritos. Estes testes foram escritos para reproduzir os sintomas. A aprovação deles indica reprodução do problema. Também foram feitos ensaios independentes de legenda tardia no Chromium e inicialização do provedor em Python. |
| Reversão | A troca para a revisão de referência levou 27 s. O teste da origem TLS passou antes e depois do retorno à versão atual. O termo de busca ficou fora dos logs de acesso verificados pelo ensaio. |

### Desempenho HTTPS · meta descumprida em três de quatro rodadas

O [teste de operação](../tests/integration/operations.test.mjs#L27) mede a página inicial por HTTPS com cinco clientes simultâneos e 50 requisições por rodada. O limite local é de 500 ms no percentil 95. **Todas as 200 respostas medidas foram HTTP 200.** O resultado geral de `bash scripts/audit-local.sh` foi código 1 por latência.

| Execução | p95 | Dentro da meta |
|---|---:|:---:|
| Auditoria completa | 568 ms | Não |
| Repetição 1 | 714 ms | Não |
| Repetição 2 | 506 ms | Não |
| Repetição 3 | 400 ms | Sim |

As três repetições usaram o mesmo teste em outro projeto descartável, com a série sintética visível e o filme retirado. O host era compartilhado. Essas medições mostram variação local e não permitem atribuir a causa a uma consulta ou estimar a capacidade de produção. Repetir em host dedicado, separar aquecimento e medir fila do PHP-FPM, tempo SQL e renderização antes de ajustar recursos.

## Limites da auditoria

A auditoria examinou a versão local com alterações em andamento. A prova de checkout limpo de `scripts/prove-foundation.sh` e o inventário histórico em outro worktree ficaram fora desta execução. O ensaio utilizou o provedor sintético. Não houve validação de gateway comercial, SMTP externo, CDN, dispositivos físicos, arquivos de 20 GiB ou restauração entre hosts. A revisão não certifica a infraestrutura de produção.
