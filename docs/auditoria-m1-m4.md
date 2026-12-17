# Auditoria M1 a M4

Escopo autorizado em 17/12/2026. Desenvolvimento, testes e homologação em ambiente local, com exemplos sintéticos mantidos no perfil de auditoria. A matriz de referência está no [plano do Cine](Cine_Plano_de_Desenvolvimento_v1.1.md#15-matriz-de-aceite).

## M1 · Catálogo web

A auditoria isolada executou seis testes PHP, três testes HTTP da fundação e um fluxo Chromium de busca, ficha, foco, favoritos, link antigo e destaques. A imagem de execução passou na inspeção de exclusões do acervo legado.

| Controle | Resultado observado |
|---|---|
| A02 · Elegibilidade e destaques | Busca, contagem, ficha, lista e seção de destaques excluem obras retiradas. A série some ao perder seu último episódio elegível. O Chromium percorreu a seleção de dois destaques. |
| A03 · Aplicação integrada | A resposta dinâmica pelo Nginx informou a revisão e o marcador do PostgreSQL. O Chromium carregou o CSS compilado. |
| A04 · Continuidade | Busca sem acentos e filtro na URL, ficha direta, foco ao voltar e biblioteca local passaram. Os favoritos são reconciliados no navegador com a seleção atual. |
| A05 · Renderização | O teste exibiu caracteres de marcação literalmente, descartou link editorial indevido e confirmou CSP ativa. |

O progresso e as preferências de legenda mantêm as chaves históricas e são reaplicados no M3. A continuidade entre origens e o ensaio de retirada durante um carrossel já aberto continuam pendentes.

## M2 · Editorial

A segunda execução isolada passou com nove testes PHP, três HTTP e o fluxo de catálogo no Chromium. O primeiro ensaio apontou uma dependência de Faker no teste que o projeto não instala. A fixture de identidade passou a gerar apenas um identificador local aleatório.

| Controle | Resultado observado |
|---|---|
| A05 · Origem e CSP | Os testes de escape de metadados, link e CSP do M1 continuaram passando com dados persistidos. |
| A06 · Acesso administrativo | Testes confirmaram cadastro público ausente, bloqueio sem MFA, recusa por papel, invalidação de sessão e código de recuperação consumido uma vez. |
| A06 · Publicação e direitos | A troca por versão pendente retornou 422, uma revisão antiga retornou 409 e a revogação retirou o filme da leitura pública sem retirar a série independente. |

A publicação e a revogação bloqueiam a mesma linha da obra em transação. O ensaio de concorrência com dois processos PostgreSQL permanece pendente.

## M3 · Vídeo

O Chromium reproduziu o HLS de teste e recebeu a faixa WebVTT em português. O mesmo fluxo autenticou um editor por MFA, enviou o MP4 ao provedor local, confirmou o processamento e registrou a retirada. O arquivo original ficou indisponível pelo caminho de entrega, inclusive com URL de reprodução ainda válida.

| Controle | Resultado observado |
|---|---|
| A07 · Retirada | Uma sessão anterior recebeu HTTP 404 em uma nova requisição com URL ainda válida. Novas autorizações e a ficha pública também retornaram 404. A primeira negativa foi observada em 265 ms a partir da ação do editor. |
| A08 · Eventos | A suíte PHP rejeitou callback sem assinatura, deduplicou retorno, reconciliou ingestão sem callback e preservou o bloqueio de versão revogada. O upload do Chromium chegou ao estado processado via integração local. |
| A09 · Player | O Chromium iniciou reprodução efetiva em 927 ms no ensaio, recebeu a faixa WebVTT e usou o manifesto com duas variantes. |

Os primeiros ensaios apontaram configuração ausente no contêiner de testes, montagem inválida do diretório temporário e encaminhamento incorreto do caminho de mídia. Os ensaios foram repetidos após os ajustes. Outros navegadores, dispositivos físicos, tratamento de cache por fornecedor externo e custo comercial permanecem pendentes.

## M4 · Homologação local

| Controle | Resultado observado |
|---|---|
| A10 · Ingresso | Proxy TLS em rede separada, CSS entregue por HTTPS e portas da origem ausentes no contêiner web. O cliente de borda não conseguiu alcançar Nginx e PHP-FPM diretamente. |
| A11 · Recuperação e reversão | O PostgreSQL foi restaurado em banco descartável em 9 s. O ensaio conferiu o SHA-256 do original sintético e reaplicou as decisões duas vezes. A reversão para a fundação levou 14 s. A obra retirada permaneceu bloqueada durante a reversão e após o retorno à versão atual. |
| A12 · Desempenho e logs | 50 respostas no proxy TLS, cinco clientes simultâneos, p95 de 366 ms e zero falhas. Os logs conservaram a rota de busca e omitiram o termo. |

O ensaio de recuperação foi repetido após o arquivo de decisões passar a ser montado em modo somente leitura no contêiner de restauração. A conferência das portas passou a usar os vínculos efetivos do contêiner. A topologia de produção foi resolvida com valores fictícios. Custos, latências comerciais, restauração entre hosts, retenção de dados e cobertura ASVS integral permanecem pendentes.

Os registros locais da execução estão em `.local/evidence/m1-catalogo.log`, `.local/evidence/m2-editorial.log`, `.local/evidence/m3-video.log` e `.local/evidence/m4-operacao.log`. A suíte final de aplicação passou com 13 testes e 81 asserções. ESLint, build Vite, Pint, Larastan e as auditorias npm e Composer também passaram.

## Referência ASVS 5.0.0

A tabela cobre os controles exercitados nesta rodada. Engenharia é responsável pela verificação local. O aceite de homologação abrange os demais controles aplicáveis e a configuração real de infraestrutura. [Catálogo oficial de requisitos](https://github.com/OWASP/ASVS/blob/master/5.0/docs_en/OWASP_Application_Security_Verification_Standard_5.0.0_en.flat.json)

| Requisito | Evidência local | Limite |
|---|---|---|
| 3.4.2 · CSP | `CatalogTest` e Chromium verificam a política no HTML e o funcionamento do catálogo. | HMR local e cabeçalhos da borda real exigem avaliações distintas. |
| 3.4.5 · Referrer | Middleware web aplica `no-referrer`. | Revisar cabeçalhos após implantação na borda. |
| 6.5.1 · Uso único | `EditorialTest` confirma que um código de recuperação usado sai da lista. | Cobertura de uso único do TOTP ainda parcial. |
| 8.3.1 · Autorização no servidor | `EditorialTest` envia operações diretamente e verifica recusa por papel e revogação de sessão. `VodTest` confirma recusa de nova entrega depois da retirada. | Escopo por titular/território e infraestrutura real aguardam homologação. |
