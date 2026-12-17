# ADR-001 · Laravel, Blade, Alpine CSP e Docker Compose

**Estado** · adotada para M0. **Responsável** · Engenharia.

O Cine precisa de renderização de catálogo, sessões, edição transacional e processamento assíncrono em uma aplicação que a equipe consiga reproduzir localmente.

A base usa Laravel 13, PHP 8.4 com FPM, Blade, Vite, PostgreSQL e Redis. Os módulos manterão os contratos do Laravel. M1 adicionará Alpine com o build compatível com CSP para interações que precisem de estado no navegador. Os arquivos do protótipo seguem disponíveis na revisão histórica para comparação.

Sail foi considerado como ambiente local. O Compose próprio permite verificar o mesmo contrato Nginx/FPM, incluir o worker e o agendador e separar a imagem de teste da imagem de execução. Uma SPA e Octane aumentariam o conjunto de tecnologias antes de haver necessidade demonstrada.

A equipe mantém os Dockerfiles, dependências travadas e testes de inicialização. Revisar a decisão se o ambiente divergir do runtime de homologação ou se medições indicarem gargalo que o monólito não consiga resolver.
