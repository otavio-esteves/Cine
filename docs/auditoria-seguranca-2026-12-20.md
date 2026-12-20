# Auditoria defensiva de segurança do Cine

A auditoria foi realizada em 20 de dezembro de 2026 sobre a revisão base `b66c315` e as alterações locais existentes no início do trabalho. O ambiente de verificação é descartável e usa dados sintéticos. O escopo inclui Laravel, PostgreSQL, Redis, Nginx, identidade e acesso editorial, entrega de mídia, configuração de produção e dependências. A validação da zona Cloudflare, do gateway externo e da infraestrutura real depende da homologação.

Este documento registra o estado que motivou as correções. Os controles atualizados e os procedimentos de homologação estão no [guia de implantação segura](seguranca-implantacao.md).

Para a liberação, priorize a proteção da origem e os limites de tráfego, a confirmação do destinatário no cadastro privilegiado e a execução da reconciliação de vídeo fora do PHP-FPM. A homologação precisa demonstrar que as medidas funcionam com o volume de catálogo e as integrações previstos.

## Achados e critérios de aceite

### Alta · Contenção de tráfego no catálogo

O limitador de busca cobre rotas de busca e requisições com `q`. A navegação comum sem `q`, as fichas, as capas, a lista e as telas de reprodução ficam fora desse limitador. A lista consulta todo o catálogo visível e gera um cartão por obra. A programação da TV consulta todos os filmes elegíveis para calcular qual está no ar. O custo de servir essas páginas aumenta com o acervo e disputa o mesmo conjunto de processos PHP-FPM usado pelas outras rotas. A capacidade depende do volume do catálogo, do ambiente e dos limites efetivos da borda. [Rotas](../routes/web.php#L19) · [Limitadores](../app/Providers/AppServiceProvider.php#L30) · [Lista](../app/Http/Controllers/CatalogController.php#L187) · [Programação](../app/Vod/CinneTv.php#L15)

**Aceite.** Definir orçamentos de tempo, conexões e requisições na borda e na origem, por tipo de tráfego. Limitar o trabalho de renderização da lista e o custo das leituras da programação, preservando a retirada de mídia. Medir respostas para navegação, busca e reprodução com catálogo representativo e acompanhar p95, 429, 5xx, saturação do PHP-FPM e conexões do banco. Usar a meta provisória de 500 ms exclusivamente no perfil local que a define. [Rate limiting da Cloudflare](https://developers.cloudflare.com/waf/rate-limiting-rules/) · [Proteção DDoS da Cloudflare](https://developers.cloudflare.com/ddos-protection/)

### Alta · Ingresso e regras efetivas da Cloudflare

O Compose vincula o Nginx a `127.0.0.1` e a aplicação exige IPs explícitos de proxies confiáveis. A proteção final depende do proxy e da rede do host. O repositório contém um proxy TLS de auditoria com dados sintéticos e um contrato para o proxy de produção. A configuração efetiva de DNS, WAF, limites, firewall IPv4 e IPv6, TLS e cabeçalhos da borda ficou pendente. [Compose de produção](../compose.production.yaml#L25) · [Configuração de proxies](../config/trustedproxy.php#L3) · [Contrato de implantação](../README.md#L50)

**Aceite.** Registrar a zona de homologação e as regras efetivamente habilitadas. Usar um túnel com conexão de saída ou autenticação de origem por mTLS com certificado próprio e restrições no host. Validar TLS estrito, cabeçalhos produzidos pelo proxy e origem acessível somente pelo caminho aprovado. Verificar a política de cache de painel, sessão, convites, autorizações e mídia. Conferir eventos e falsos positivos usando buscas com acentos, login com MFA, webhooks assinados de homologação e reprodução normal. [Cloudflare Tunnel](https://developers.cloudflare.com/cloudflare-one/networks/connectors/cloudflare-tunnel/) · [Authenticated Origin Pulls](https://developers.cloudflare.com/ssl/origin-configuration/authenticated-origin-pull/) · [Cache na origem](https://developers.cloudflare.com/cache/concepts/cache-control/) · [Security Events](https://developers.cloudflare.com/waf/analytics/security-events/)

### Alta · Convites com papéis privilegiados

Os convites são individuais, de uso único, guardados por hash e válidos por 24 horas. O painel exibe um link para entrega manual. A aceitação cria a conta com os papéis do convite, inclusive gestão de contas, sem confirmar o controle do endereço cadastrado. O link funciona como prova de identidade no cadastro. MFA é exigido para entrar no painel, mas seu primeiro cadastro ocorre depois da criação da conta. [Emissão e aceitação](../app/Http/Controllers/IdentityController.php#L30) · [Entrega do convite](../resources/views/admin/accounts.blade.php#L9) · [Controle de MFA](../app/Http/Middleware/ConfirmedSecondFactor.php#L12)

**Aceite.** Vincular a ativação à confirmação do endereço ou à identidade do provedor corporativo antes de conceder papéis privilegiados. Adotar revogação de convites pendentes e autenticação resistente a phishing para contas de gestão. Registrar emissão, revogação e aceite sem material de autenticação. Cobrir vencimento, uso único e concorrência no aceite.

### Alta com VOD ativo · Reconciliação ocupa processos HTTP

O callback grava o evento e agenda a reconciliação no encerramento da própria requisição PHP. O reconciliador percorre até 25 ingestões por rodada e pode consultar o gateway a cada uma, com timeout de quatro segundos por consulta. A resposta ao provedor pode ser enviada antes do trabalho, mas o processo PHP-FPM continua ocupado. Em indisponibilidade do gateway ou com uma fila acumulada, o processamento concorre com catálogo e painel pelos mesmos processos. [Callback](../app/Http/Controllers/VodController.php#L174) · [Reconciliação](../app/Vod/Reconcile.php#L58) · [Timeout do gateway](../app/Vod/VodGateway.php#L71) · [PHP-FPM](../docker/php/www-cine.conf#L2)

**Aceite.** Executar o trabalho em fila após a gravação durável, mantendo a recuperação pelo agendador. Limitar concorrência e tempo de processamento por tarefa. Verificar que atrasos do gateway não comprometem o catálogo e que callbacks repetidos preservam o resultado e a retirada da obra.

### Média · Permissões operacionais e trilha de auditoria

O Compose fornece a mesma identidade de PostgreSQL à aplicação, ao processo de fila e ao agendador. As permissões concedidas no banco gerenciado e a credencial que executará as migrações não são demonstradas. A trilha de decisões grava no próprio banco. A leitura editorial de fichas usa o requisito geral de uma conta com algum papel, enquanto alterações passam por verificações específicas. A matriz de permissões deve definir também quais papéis precisam ler rascunhos e observações internas. [Credenciais do Compose](../compose.production.yaml#L4) · [Gravação de auditoria](../app/Editorial/Audit.php#L9) · [Rotas editoriais](../routes/web.php#L70) · [Leitura da ficha](../app/Http/Controllers/EditorialController.php#L96)

**Aceite.** Separar migração e tarefas operacionais quando exigirem permissões diferentes. Validar os privilégios efetivos, proteger alterações e exclusões da trilha e preservar a exportação independente. Documentar a decisão sobre leitura de rascunhos, arte, observações e armazenamento por papel. Cobrir as permissões da matriz com contas sintéticas. [Privilégio mínimo no PostgreSQL para a aplicação](https://cheatsheetseries.owasp.org/cheatsheets/SQL_Injection_Prevention_Cheat_Sheet.html)

### Média · Acesso e retirada de mídia em produção

O Cine verifica a elegibilidade antes de autorizar a reprodução e exige uma credencial interna na consulta do gateway. O protocolo de produção exige essa consulta antes de passar manifestos e segmentos, inclusive quando há cache interno. Sua implementação está fora do repositório auditado. O provedor sintético valida o contrato local. [Autorização de reprodução](../app/Http/Controllers/VodController.php#L72) · [Contrato de produção](../docs/operacao-local.md#L72)

**Aceite.** Medir em homologação o tempo até a recusa após retirada com cache aquecido, expiração, interrupção da origem e restauração. Restringir o canal de autorização a uma rota de serviço, retirar credenciais e URLs temporárias dos registros da borda e comprovar quotas de ingestão e processamento.

## Cobertura técnica

| Tema | Evidência no código e na suíte | Limite da evidência |
|---|---|---|
| Injeção SQL | Busca pública, busca editorial e alternativas mantêm entradas em parâmetros. A seleção de ordenação pública é restrita a opções conhecidas. A regressão de busca verifica o parâmetro observado pelo Laravel em uma execução com PostgreSQL. | Revisão dos pontos SQL encontrados no código. Privilégios reais do banco aguardam verificação. |
| Autorização | A suíte verifica MFA, papéis, gestão de contas, exclusão, retirada e invalidação de sessões. A publicação agendada revalida o papel e a versão da sessão antes de publicar. | A política sobre leitura de rascunhos e a aceitação de convites privilegiados requerem decisão e cobertura adicional. |
| Limites de requisição | Uma regressão reduz o limiar apenas durante o teste, verifica o 429 e confirma que outro cliente ainda pode buscar. A suíte também verifica o contador com o limite normal e a confiança por IP do proxy. | Isolamento local e validação do limite da aplicação. A resistência a DDoS e a topologia de produção aguardam evidência própria. |
| Integridade de sessão e conteúdo | Formulários usam CSRF, o painel exige sessão vigente, o Blade escapa metadados, e a CSP restringe scripts e incorporação. O retorno de mídia tem validação de autenticidade e deduplicação. | Confirmar cabeçalhos efetivos na borda, retenção dos registros e comportamento em concorrência com Redis e SMTP de homologação. |

[Testes de defesa](../tests/Feature/SecurityControlsTest.php) · [Testes de proxy e busca](../tests/Feature/CatalogTest.php#L219) · [Testes do painel](../tests/Feature/EditorialTest.php#L186) · [Testes de vídeo](../tests/Feature/VodTest.php#L49)

## Resultados desta rodada

A verificação integrada foi executada com `bash scripts/audit-local.sh`. O registro local está em `.local/evidence/seguranca-2026-12-20.log`.

- Laravel com PostgreSQL descartável passou em 75 testes e 1.201 asserções, incluindo as novas verificações de parâmetros SQL e do retorno HTTP 429.
- No Nginx local, a tela de login respondeu com CSP e `no-store`. O envio do formulário vazio sem o token CSRF retornou HTTP 419.
- Os três testes HTTP, os quatro testes de catálogo e os seis testes de vídeo passaram. No provedor sintético, a primeira recusa a uma sessão anterior foi observada 1.363 ms depois da ação de retirada.
- O ensaio de restauração isolada levou 31 s. O teste confirmou que o conteúdo retirado continuava indisponível e que o episódio de controle reproduzia com legenda.
- No proxy TLS local, 50 requisições normais com cinco clientes retornaram HTTP 200, com p95 de 227 ms. O cliente do ensaio ficou isolado da origem Nginx e do PHP-FPM. O log de acesso registrou a rota de busca e omitiu o termo consultado.
- A reversão para a revisão base levou 21 s. A verificação confirmou que a retirada permaneceu efetiva durante a reversão e após o retorno à versão auditada.
- PHPStan concluiu sem erros. Pint aprovou o novo arquivo de testes. `composer audit --locked` e `npm audit --package-lock-only` retornaram zero alertas nas bases consultadas.
- A resolução do Compose de produção com valores sintéticos confirmou a porta web limitada a loopback, a ausência de publicação de portas nos processos de aplicação, fila e agendamento, o modo de leitura dos contêineres, o debug desligado, os cookies `Secure`, o PostgreSQL com `verify-full` e a configuração TLS do Redis.

## Referências da Cloudflare

A Cloudflare publica o catálogo de conjuntos gerenciados e o histórico de mudanças. O projeto OWASP mantém o repositório público do Core Rule Set. A Cloudflare oferece sua própria implementação desse conjunto e também o Cloudflare Managed Ruleset. Aplique a configuração compatível com a tecnologia e o plano da zona, revise exceções por rota e valide o tráfego legítimo antes de impor ações de bloqueio adicionais. A verificação de controles da aplicação segue o ASVS definido no plano do Cine. [Regras gerenciadas](https://developers.cloudflare.com/waf/managed-rules/) · [Histórico do WAF](https://developers.cloudflare.com/waf/change-log/) · [Core Rule Set na Cloudflare](https://developers.cloudflare.com/waf/managed-rules/reference/owasp-core-ruleset/) · [Projeto público OWASP CRS](https://coreruleset.org/) · [OWASP ASVS](https://asvs.owasp.org/)
