# Consolidação técnica do Cine

A intervenção começou em `d352dab`, com alterações em andamento em catálogo, TMDB, armazenamento, reprodução e testes. O pacote auditado incorpora esse trabalho local. Os ensaios usam projetos descartáveis, dados de teste e mídia gerada pelo FFmpeg.

## Diagnóstico e prioridades

| Prioridade | Achado | Correção ou condição de aceite |
|---|---|---|
| P0 | Nenhum encontrado nos controles revistos. | A borda, as credenciais, a capacidade e o gateway reais ainda exigem homologação. |
| P1 | Cada entrega de mídia abria a sessão web e dependia do Redis. A decisão de publicação podia combinar leituras de instantes distintos. | A rota privada usa um snapshot PostgreSQL sem sessão. O bearer, a lista de IPs em produção e a decisão de disponibilidade continuam no caminho de entrega. |
| P1 | O provedor local promovia o arquivo antes de registrar processamento. Uma interrupção nesse intervalo deixava o upload sem retomada automática. | A promoção atômica do arquivo recebido permite identificar originais completos na inicialização. O gateway externo precisa comprovar seu próprio mecanismo de recuperação. |
| P1 | O worker usava o driver de falhas do Laravel sem a tabela `failed_jobs`. | Migração reversível, persistência pelo driver nativo e permissão de gravação para a conta de processamento. |
| P2 | Falhas de Redis e de reconciliação tinham sinalização operacional irregular. | Resposta temporária com HTTP 503, registro sanitizado, métricas da fila e contagem de ingestões atrasadas. |
| P2 | O Docker reinstalava utilitários do Composer ao editar o código. | O estágio de ferramentas precede a cópia do código. A inspeção exige processos sem root e sistema de arquivos raiz somente leitura. |
| P2 | Uma pane de rede podia deixar a paginação esperando indefinidamente. O player podia esconder o controle com foco de teclado. | A paginação libera a navegação por link ao atingir o prazo. O controle focado pelo teclado permanece disponível. |
| P2 | Consultas de catálogo com contagem e busca textual e a rotação do canal continuam sensíveis ao crescimento do acervo. | Permanecem para o ensaio de volume com distribuição representativa de dados. Os índices existentes atenderam ao caminho medido de autorização. |
| P3 | Parte das evidências antigas reflete revisões anteriores. | Os registros de marcos continuam históricos. Este relatório identifica a revisão de partida, as limitações e os ensaios da consolidação. |

## Arquitetura e arquivos

Laravel, Blade, Alpine CSP e Vite atendem o catálogo e o editorial. Nginx entrega os assets versionados e encaminha PHP ao FPM. PostgreSQL mantém a publicação, a identidade e as ingestões. Redis atende sessões, limites e fila. Worker e agendador usam a imagem PHP da aplicação. O gateway recebe MP4/MKV e entrega HLS. A aplicação decide a disponibilidade de cada versão e conserva os controles de retirada. A carga de segmentos e transcodificação deve ser dimensionada na infraestrutura de vídeo. A aplicação precisa suportar a taxa de autorizações que essa distribuição gera.

| Área | Arquivos alterados nesta intervenção |
|---|---|
| Autorização e dependências | `app/Vod/Playback.php`, `bootstrap/app.php`, `routes/web.php`, `docker/nginx/default.conf` |
| VOD local | `docker/vod/service.py`, `tests/vod_restart.py` |
| Banco, filas e operação | `app/Vod/Reconcile.php`, `routes/console.php`, `database/migrations/2026_12_20_040000_create_failed_jobs_table.php`, `docker/postgres/runtime-grants.sql` |
| Runtime, Compose e CI | `Dockerfile`, `compose.yaml`, `compose.production.yaml`, `.github/workflows/ci.yml`, `scripts/bootstrap.sh`, `scripts/check-package.sh` |
| Interface | `resources/js/catalog-pagination.js`, `resources/js/player.js`, `resources/css/catalog.css` |
| Verificação | `scripts/audit-local.sh`, `scripts/benchmark-playback.php`, `tests/Feature/FoundationTest.php`, `tests/Feature/VodTest.php`, `tests/integration/vod.test.mjs` |
| Documentação | `README.md`, `docs/operacao-local.md`, `docs/seguranca-implantacao.md`, este relatório |

## Verificações e indicadores

| Sinal | Medição | Objetivo de homologação |
|---|---|---|
| Catálogo disponível | Sondas de início e ficha e proporção de respostas válidas por mês | 99,9% |
| HTTP dinâmico | p95 por rota e percentual de respostas 5xx | p95 até 500 ms e 5xx abaixo de 0,5% no cenário definido |
| Reprodução | Do comando até o primeiro quadro e proporção de tentativas sem quadro | p95 até 3 s, com falhas contabilizadas |
| Processamento | Variação das falhas registradas e idade da ingestão mais antiga com tentativa vencida | Alertar atraso acima de 120 s em duas coletas consecutivas com intervalo de um minuto |
| Recuperação | Tempo até a primeira reprodução válida e idade da última cópia consistente | RTO de até 4 h e RPO de até 24 h no cenário de desastre |

As metas de disponibilidade, reprodução e recuperação seguem o plano do Cine. O ensaio curto exercita o perfil local, com medição independente para o caminho de autorização. [Plano de desenvolvimento](Cine_Plano_de_Desenvolvimento_v1.1.md#112-metas-propostas)

O host Linux amd64 compartilhado usa Intel Core i7-4510U com quatro CPUs lógicas e 15 GiB de RAM. A auditoria usou Docker 29.10.2, Compose 5.8.1, PHP 8.4.29, PostgreSQL 18.7, Redis 8.12.2, Node 24.24.0 e Chromium do Playwright 1.62.1. O perfil local do VOD tem um processo de conversão, limite de 1 CPU, 256 MiB e arquivos temporários de até 64 MiB.

| Verificação | Evidência desta intervenção |
|---|---|
| Banco | A instalação aplicou todas as migrações em banco vazio. O ensaio reverteu e reaplicou a migração de falhas. O papel do worker inseriu um registro e contou a linha. O papel web ficou sem escrita nessa tabela, e o worker ficou sem alteração e exclusão. |
| Concorrência | Duas conexões disputaram publicação e retirada na mesma revisão. A publicação confirmou, a retirada recebeu HTTP 409 após 740 ms e houve um único evento na trilha de auditoria. |
| Dependências | Composer e npm retornaram zero alertas nas bases consultadas. O lock do Composer fixa Laravel 13.48.0, Fortify 1.45.0, 96 pacotes de execução e 41 de desenvolvimento. O lock do npm contém 129 entradas de dependência, incluindo variantes de plataforma. |
| Qualidade de código | PHPStan passou. Pint passou em 87 arquivos depois de corrigir uma divergência de estilo em `Reconcile.php`. ESLint e a suíte de destaques passaram no Node fixado. A suíte PHP passou com 86 testes e 1.340 asserções usando o código revisado e PostgreSQL descartável. |
| Build e empacotamento | Dois builds Vite produziram os mesmos SHA-256 para 20 arquivos. A inspeção conferiu assets iguais em Nginx e PHP, revisão, raiz somente leitura e a mesma imagem para aplicação, worker e agendador. Os repositórios APT consultados durante a construção continuam sujeitos a atualizações. A igualdade binária de imagens OCI reconstruídas em datas diferentes fica em aberto. |
| Rede e falhas | Durante a parada do Redis, a página retornou 503 com `Retry-After: 2`. A rota privada retornou 204 sem cookie e retomou o fluxo normal após a volta do Redis. A auditoria confirmou rede interna e código de autorização igual ao do checkout na imagem em execução. |
| Navegador | Três verificações do pacote, quatro cenários de catálogo e sete cenários de vídeo passaram no Chromium. A referência histórica também passou em seis cenários de Chromium com imagens, vídeos e legendas substituídos por amostras sintéticas durante o ensaio. A verificação de inventário passou em um checkout descartável da referência. |
| VOD em isolamento | Retomada de MKV, preservação de upload incompleto, recusa de backup divergente e recuperação do HLS em volume vazio passaram. O áudio do HLS começou em 8,522 s para um atraso sintético de 8,5 s. O empacotamento preservou os pacotes Dolby Digital Plus 5.1 e manteve alinhada a variante mais leve com segmentos irregulares. No cenário de ponta a ponta, a reprodução efetiva iniciou em 1.955 ms e a primeira negativa após a retirada foi observada em 1.889 ms. |
| Configuração de produção | O Compose foi resolvido com domínios fictícios. A verificação confirmou imagens por digest, três contas PostgreSQL distintas, TLS do banco e origem web em loopback. |
| Recuperação | A restauração local levou 33 s, conferiu o original, reaplicou as decisões duas vezes e reproduziu com legenda o episódio de controle, preservando a retirada do filme. Os 80 s entre a cópia e o começo da restauração descrevem o cenário sintético. A reversão dos quatro serviços para `d352dabe8ecd` levou 24 s. A retirada continuou efetiva na versão anterior e no retorno à versão auditada. |

Os registros da intervenção ficam em `.local/evidence/consolidacao-*.log`. O primeiro plano de autorização consolidada aumentou o trabalho de planejamento. A revisão passou a localizar o eventual episódio por chave e a avaliar a elegibilidade da obra uma vez. A interface de instalação isolada também passou a exibir a rede interna após a primeira execução imprimir uma porta indisponível.

## Comparação de desempenho

O ensaio usou as implementações de `d352dab` e do checkout auditado no mesmo processo PHP, na mesma conexão PostgreSQL e sobre a mesma transação. Foram 2.500 filmes sintéticos e as duas obras de controle, com 20 chamadas de aquecimento e 200 amostras por combinação. As chamadas foram intercaladas. A medição inclui PHP, rede Docker e consultas PostgreSQL, com outras cargas no host.

| Caminho | Consultas antes → depois | p50 antes → depois | p95 antes → depois |
|---|---:|---:|---:|
| Autorização de filme | 2 → 1 | 10,050 → 11,646 ms | 25,189 → 24,057 ms |
| Autorização de episódio | 3 → 1 | 12,186 → 11,361 ms | 21,771 → 19,856 ms |

O p50 de filme aumentou. O p95 caiu cerca de 4,5% em filme e 8,8% em episódio nessa rodada. Os planos registraram buscas por chave primária para mídia, obra e arte. O PostgreSQL preferiu varreduras curtas nas tabelas de temporada e episódio que tinham uma linha cada. Os resultados sustentam a redução de consultas e o uso de um snapshot. A amostra mede um cliente, com catálogo sintético de baixa cardinalidade de séries, e deixa em aberto a capacidade horizontal, o consumo por rota e a distribuição de vídeo. [Procedimento de medição](operacao-local.md#perfil-de-carga)

No ensaio de HTTP, cinco clientes concluíram 50 requisições pelo proxy TLS isolado, com p95 de 171 ms e zero falhas. O proxy aplicou o limite de teste e impediu acesso direto do cliente à origem. A rotina confirmou a categoria de busca no log sem registrar o termo. A medição observou a origem PHP com acervo sintético. A taxa de manifestos, segmentos e autorizações simultâneas do gateway precisa de uma medição própria.

Uma amostra do Docker depois da inicialização, fora da carga HTTP, registrou 43 MiB na aplicação, 3 MiB no Nginx, 34 MiB no worker, 39 MiB no PostgreSQL e 18 MiB no Redis. A CPU da aplicação estava próxima de zero e os serviços de dados estavam abaixo de 4% nessa leitura. O dimensionamento do FPM e dos limites de memória requer uma série temporal sob carga e durante reinicializações.

## Condições de homologação

- Validar gateway HTTPS, rede privada de autorização, revogação com cache aquecido, limites de upload, concorrência e entrega adaptativa em navegadores e dispositivos reais.
- Homologar TLS e WAF da borda, SMTP, PostgreSQL e Redis gerenciados, coleta de métricas e alertas e retenção e restauração entre hosts. Configurar as verificações obrigatórias no GitHub e manter a autorização humana para a promoção.
- Dimensionar conexões, FPM, fila e autorização de mídia com tráfego sintético representativo. Medir consumo, latência e recuperação em uma janela com carga controlada e registrar as metas por ambiente. O perfil curto do repositório usa 50 respostas e cinco clientes, com p95 de até 500 ms.
- Completar os controles aplicáveis de segurança e acessibilidade, incluindo navegação com tecnologia assistiva, contraste e compatibilidade entre navegadores. As verificações automatizadas cobrem regressões selecionadas. [OWASP ASVS 5.0.0](https://asvs.owasp.org/) · [WCAG 2.2](https://www.w3.org/TR/WCAG22/)

## Avaliação técnica

| Critério | Pontos | Máximo | Evidência e limite |
|---|---:|---:|---|
| Arquitetura | 14 | 15 | Aplicação web, persistência e VOD têm responsabilidades definidas. A autorização segue a fonte de verdade do catálogo. A topologia real do gateway aguarda homologação. |
| Qualidade e manutenção do código | 13 | 15 | PHPStan, Pint e ESLint passaram. As alterações foram incrementais. Os fluxos extensos do editorial e do player ainda concentram responsabilidades. |
| Banco de dados | 9 | 10 | Instalação, reversão de migração, privilégios, conflito concorrente e planos conferidos no PostgreSQL. O crescimento e a manutenção de índices dependem de um acervo representativo. |
| Desempenho e escalabilidade | 10 | 15 | Uma consulta por autorização e p95 comparado sobre dados sintéticos. O p50 de filme subiu e capacidade de aplicações, conexões, cache e vídeo em escala aguardam ensaios próprios. |
| Segurança defensiva | 13 | 15 | Testes de MFA, autorização, sessões, webhooks e retirada, privilégios verificados e auditorias de dependências sem alerta. ASVS completo e controles da borda real aguardam homologação. |
| Infraestrutura e Docker | 8 | 10 | Instalação com volumes vazios, inspeção de pacote, digests, TLS e papéis separados na composição. A reprodução binária de OCI e a implantação real ficam em aberto. |
| Testes e integração contínua | 9 | 10 | Suítes locais em PostgreSQL, Chromium e FFmpeg, incluindo falhas e regressões. Execução da revisão no GitHub e validação em outros navegadores aguardam confirmação. |
| Resiliência e observabilidade | 4 | 5 | Falha de Redis exercitada, fila instrumentada, HLS restaurado e identificação de requisições. Coleta durável e recuperação entre hosts pendentes. |
| Documentação | 4 | 5 | Procedimentos, métricas e limites atualizados e vinculados a registros. Os documentos de marcos continuam como histórico. |
| **Total** | **84** | **100** | **Resultado dos controles e cenários exercitados nesta intervenção.** |
