# Casa das Fardas — nova loja WordPress + WooCommerce

Redesign integral da loja [casadasfardas.pt](https://www.casadasfardas.pt/) (Amazonas Indústria, Lda., Alcantarilha): tema próprio, plugin de negócio, catálogo real migrado da loja antiga, pedidos de orçamento para empresas, checkout WooCommerce e SEO de migração.

> **Estado: staging local, não publicado.** O site atual, o DNS e os pagamentos reais não foram alterados.
> Os preços importados vêm da loja antiga e **ainda não foram validados** pelo cliente; o pagamento é um gateway de teste.
> Ver [`docs/RESUMO.md`](docs/RESUMO.md) (implementado / testado / pendente) e [`docs/LAUNCH-CHECKLIST.md`](docs/LAUNCH-CHECKLIST.md).

## Arranque

Requisitos: Docker (`docker compose` ou `docker-compose`), porta 8092 livre, Internet na primeira instalação. Python 3.9+ apenas para voltar a recolher o catálogo.

```bash
bin/setup.sh
```

| | |
|---|---|
| Loja | <http://casadasfardas.localhost:8092/> |
| Backoffice | <http://casadasfardas.localhost:8092/wp-admin/> — credenciais em `.credentials.local` (geradas na instalação, não versionadas) |
| Emails (Mailpit) | <http://localhost:8028> — **todo** o email local é capturado aqui |

`bin/setup.sh` é idempotente: instala WordPress (pt_PT), WooCommerce, o tema e o plugin, configura a loja (`wp cdf setup`), cria as categorias e o destino das URLs antigas (`wp cdf categories`), as cores e tamanhos do cliente (`wp cdf attributes`), importa as fotografias do cliente para a biblioteca de media (`wp cdf media`) e cria as páginas e menus (`wp cdf pages`). `bin/setup.sh --reset` apaga tudo e reinstala de raiz.

### Catálogo vazio, cores, tamanhos e fotografias (26/11/2026)

A pedido do cliente, **todos os produtos importados da loja antiga e as respetivas fotografias foram apagados**: o catálogo passa a ser criado no backoffice. Ficam as 106 categorias e as 6 marcas. As URLs antigas de artigos e cores continuam a dar 301, agora para a categoria do artigo (`catalog/legacy-redirects.json`, carregado por `wp cdf categories`).

**Cores e tamanhos** — tabelas do cliente em `catalog/atributos/` (`cores.csv`: 266 cores com código COR/BIC; `tamanhos.csv`: 113 tamanhos em 8 grupos), aplicadas com `bin/wp cdf attributes` (idempotente). Em **Produtos → Atributos** ficam o atributo «Cor» e um atributo por grupo de tamanhos («Tamanho: Calçado EU», «Tamanho: Luvas»…), para que ao criar um produto variável se escolha o grupo certo e «Selecionar todos» traga só esses valores. Na loja aparecem como «Cor» e «Tamanho», com amostras clicáveis e filtros. Para mudar as tabelas: editar os CSV e correr de novo o comando (termos retirados só são apagados se nenhum produto os usar).

**Fotografias** — 3660 fotografias WebP 1500×1500 dos fornecedores (CLS, Valento, Workteam, Toptex, Lavoro, Tagi/Belcamp, Folk & Ross, Payper) em `audit/media/biblioteca/<marca>/`, importadas para a biblioteca de media com `bin/wp cdf media` (sem duplicar; título = nome do ficheiro, pesquisável pela referência; marca na legenda). Para acrescentar fotografias: copiar para uma pasta de marca e correr o comando de novo. As imagens das categorias principais e das páginas usam fotografias desta biblioteca.

**Num servidor já instalado** (fazer cópia da base de dados antes):

```bash
git pull
bin/wp cdf purge-products --yes   # apaga os produtos importados
bin/wp cdf purge-media --yes      # apaga as fotografias da loja antiga
bin/wp cdf categories             # carrega o destino das URLs antigas
bin/wp cdf attributes             # cores e tamanhos
bin/wp cdf media                  # fotografias novas (demora: gera as miniaturas)
bin/wp cdf pages --force          # imagens das páginas, categorias e menus
```

Num servidor sem Docker, os mesmos comandos correm com o WP-CLI do alojamento, definindo `CDF_IMPORT_DIR` para a pasta que contém `catalog/` e `media/` (ver `docker-compose.yml`).

## Publicar no servidor com um pacote completo

Alternativa aos comandos acima quando o alojamento não tem SSH/WP-CLI, ou para substituir o site de uma vez: gera-se a partir do ambiente local um pacote com o WordPress completo e a base de dados, e substitui-se o que está no servidor. É assim que o staging (`https://www.casadasfardas.pixart.pt`) é atualizado.

**O pacote nunca entra no repositório** (que é público): a base de dados contém o hash das palavras-passe dos utilizadores. Fica numa pasta local e é transferido por FTP/painel do alojamento.

### Gerar o pacote (local)

1. Cópia da base de dados local: `bin/wp db export /exports/pacote-origem.sql`.
2. Limpar os dados de teste: pedidos de orçamento (`cdf_quote`), encomendas e notas, clientes fictícios e a conta interna `cdf-admin`, sessões, transientes e tarefas pendentes de produtos já apagados. Pôr `blog_public` a `0` (staging).
3. Trocar os emails de teste (`…@casadasfardas.test`) das notificações por um endereço real da equipa.
4. Exportar com o endereço do servidor, sem alterar a base local:

   ```bash
   bin/wp search-replace 'http://casadasfardas.localhost:8092' 'https://www.casadasfardas.pixart.pt' \
     --all-tables-with-prefix --precise --export=/exports/casadasfardas-servidor.sql
   ```

5. Repor a base local (dados de teste para os testes automáticos): `bin/wp db import /exports/pacote-origem.sql`.
6. Copiar do contentor a pasta do WordPress **sem** `wp-config.php`, `wp-config-docker.php`, `wp-content/uploads/wc-logs` nem os temas `twentytwenty*`, e juntar um `wp-config-exemplo.php` com chaves novas, `$table_prefix = 'wp_'`, `WP_HOME`/`WP_SITEURL` e `WP_ENVIRONMENT_TYPE` = `staging`. Comprimir com os ficheiros na raiz do zip.
7. Confirmar que o `.sql` não tem `localhost` nem `@casadasfardas.test`.

Resultado: `casadasfardas-wordpress-completo.zip` (WordPress, tema, plugins, traduções, uploads com miniaturas) + `base-de-dados.sql` + `LEIA-ME.txt`.

### Substituir no servidor

1. Cópia de segurança dos ficheiros e da base de dados do servidor (a importação substitui tudo, incluindo encomendas e utilizadores criados lá).
2. Guardar o `wp-config.php` do servidor; apagar o conteúdo da pasta do site e extrair o zip.
3. Repor o `wp-config.php` e acrescentar `define( 'WP_ENVIRONMENT_TYPE', 'staging' );` (sem isto o WordPress assume produção: o site fica indexável e os orçamentos vão para a empresa). Confirmar `$table_prefix = 'wp_';`. Sem `wp-config.php`, preencher a base de dados em `wp-config-exemplo.php` e mudar-lhe o nome.
4. Esvaziar a base de dados e importar `base-de-dados.sql`. **Não** deixar o `.sql` na pasta pública.
5. No wp-admin: Definições → Ligações permanentes → «Guardar». Limpar a cache do alojamento/CDN, se houver.

Requisitos: WordPress 7.1+ (a base de dados vem desta versão), PHP 8.1+, MySQL 8 / MariaDB 10.6+, Apache com `mod_rewrite` (ou regras equivalentes em nginx).

## Versões efetivamente instaladas

| Componente | Versão |
|---|---|
| WordPress | 7.1.2 (imagem `wordpress:7.1-php8.3-apache`) |
| PHP | 8.3 |
| WooCommerce | 11.1.2 (HPOS ativo, checkout clássico) |
| MariaDB | 11.4 |
| Plugins de terceiros | **só o WooCommerce** (Brands incluído no WooCommerce) |

## Estrutura

| Caminho | Conteúdo |
|---|---|
| `wp-content/themes/casadasfardas/` | Tema próprio (apresentação): `theme.json`, cabeçalho com mega menu, templates WooCommerce mínimos (`woocommerce/`), CSS/JS por componente, fontes locais OFL, logótipo original. |
| `wp-content/plugins/cdf-core/` | Lógica de negócio: dados da empresa, preços/IVA, tamanhos, NIF, pesquisa por referência, filtros, orçamento com anexos privados, blocos dinâmicos, SEO, redirecionamentos, privacidade, gateway de teste, importador e WP-CLI. |
| `audit/` | Recolha pública da loja antiga: `scripts/crawl.py` (cache, retoma, robots.txt respeitado), `scripts/build_catalog.py` (normalização), `data/` (JSON brutos), `raw/` (amostras HTML). `media/biblioteca/` (fotografias do cliente por marca) e `media/editorial/` (fotografias dos setores). |
| `catalog/catalog.json` | Catálogo normalizado da loja antiga (fotografias e mapa de redirecionamentos). |
| `catalog/atributos/` | Tabelas de cores e tamanhos do cliente (`wp cdf attributes`). |
| `docs/` | Documentação, inventários, mapa de redirecionamentos, QA, capturas. |
| `tools/` | Testes Playwright + axe, verificação do editor de blocos, capturas, Lighthouse. |
| `bin/` | `setup.sh`, `wp` (atalho WP-CLI), `test-fixtures.sh`. |

## Comandos

```bash
bin/wp cdf status                                   # resumo da loja
bin/wp cdf import --dry-run                         # valida o catálogo sem escrever
bin/wp cdf categories && bin/wp cdf pages --force   # reaplica a estrutura de categorias (class-taxonomy.php) e refaz menus
bin/wp cdf attributes [--dry-run]                   # aplica as tabelas de cores e tamanhos (catalog/atributos/*.csv)
bin/wp cdf purge-products [--dry-run]               # apaga todos os produtos (pede confirmação; regista o destino das URLs antigas)
bin/wp cdf media [--dry-run]                        # importa as fotografias de audit/media/biblioteca/<marca>/ (sem duplicar)
bin/wp cdf purge-media [--dry-run]                  # apaga as fotografias da loja antiga (pede confirmação)
bin/wp cdf fixtures create|delete                   # produtos de TESTE (os testes criam-nos e apagam-nos sozinhos)
bin/wp cdf import --yes --skip-images               # reimporta os produtos da loja antiga sem fotografias (pede confirmação)
bin/wp cdf pages                                    # páginas e menus (não sobrepõe edições; --force repõe)
bin/wp cdf redirects /docs/inventario/content-inventory.csv /docs/inventario/redirect-map.csv --base-url=http://wordpress   # gera e testa o mapa
bin/test-fixtures.sh                                # clientes e encomenda de teste
```

Recolher de novo o catálogo público (só leitura, 1 pedido de cada vez, com cache):

```bash
python3 -m venv .venv && .venv/bin/pip install requests pillow
.venv/bin/python audit/scripts/crawl.py all
.venv/bin/python audit/scripts/build_catalog.py
```

Testes:

```bash
cd tools && npm install
npx playwright test                 # funcionais, SEO, acessibilidade (axe), responsivo — cria e apaga os produtos de teste
node editor-check.mjs               # todas as páginas abrem no editor sem blocos inválidos
node screenshots.mjs                # capturas em docs/capturas
./lighthouse.sh                     # laboratório (mobile/desktop)
```

## Operação (backoffice)

- **WooCommerce → Casa das Fardas**: morada, telefone, emails, horário, barra informativa, modo do catálogo (Loja / Só orçamento), email que recebe orçamentos, prazo de conservação dos pedidos.
- **WooCommerce → Orçamentos**: pedidos de orçamento e contacto, com anexo (download só para gestores) e estado Novo/Respondido.
- **WooCommerce → URLs antigas**: endereços da loja antiga pedidos sem destino.
- **Produtos**: coluna «Preço» com o estado de validação; ação em massa «Marcar preço como validado»; caixa «Origem (loja antiga)» em cada produto.
- **Páginas**: homepage, setores, personalização, sobre, contactos e orçamento são blocos editáveis (inclui blocos «Produtos da loja», «Categorias da loja», «Formulário», «Dados de contacto»).
- **Aspeto → Menus**: menu principal (mega menu) e menus do rodapé.

## Documentação

[Resumo](docs/RESUMO.md) · [Sistema de design](docs/DESIGN-SYSTEM.md) · [SEO e migração](docs/SEO-MIGRATION.md) · [QA](docs/QA-REPORT.md) · [Checklist de lançamento](docs/LAUNCH-CHECKLIST.md) · [Arquitetura e plugins](docs/ARQUITETURA.md) · [Relatório de importação e lacunas](docs/IMPORTACAO.md) · [Inventário](docs/inventario/content-inventory.csv) · [Redirecionamentos](docs/inventario/redirect-map.csv) · [Capturas](docs/capturas/)
