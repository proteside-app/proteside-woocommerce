# Proteside para WooCommerce

> [English](README.md) · [Español](README.es.md)

**Download:** o pacote para instalar está anexado à [versão mais recente](https://github.com/proteside-app/proteside-woocommerce/releases/latest). Este repositório é publicado pela equipe Proteside apenas para download e não aceita contribuições. Dúvidas: [team@proteside.com](mailto:team@proteside.com).

Plugin WordPress/WooCommerce que carrega a proteção client-side de checkout do **Proteside**
(PCI DSS 4.0, requisitos 6.4.3 e 11.6.1) nas suas páginas de pagamento usando a sua chave pública do SDK.

- Versão do plugin: **1.1.4** · bootstrapper embutido: **1.1.3**
- Requer WordPress 6.7+, PHP 7.4+, WooCommerce 7.1+ (testado até WP 7.2 / WC 11.4)
- Licença: GPLv2 ou posterior

## O que ele faz

O Proteside é um serviço de segurança client-side que monitora o seu checkout **no navegador do
comprador** contra e-skimming / Magecart, adulteração de pagamento (Pix, cartão, cripto), injeção de
scripts maliciosos, sequestro de formulários e fraude por overlay. Este plugin reproduz a instalação
canônica do dashboard Proteside nas páginas que você escolher:

```html
<!-- Proteside Start -->
<script data-cfasync="false" data-no-optimize="1" data-nowprocket data-pagespeed-no-defer>/* bootstrapper 1.1.3, inline, síncrono (+ config inline opcional) */</script>
<script async src="https://cdn.proteside.com/v1/shield.js" data-key="pk_live_…" data-api="https://app.proteside.com/api/sdk"></script>
<!-- Proteside End -->
```

1. O **bootstrapper** vem no pacote do plugin (nunca é baixado da CDN em runtime), impresso inline e
   de forma síncrona como o primeiro script do `<head>`.
2. O **shield.js** é carregado `async` da CDN do Proteside com `data-key` e `data-api`
   (mais o `data-calibration` opcional). Não existem outros atributos.
3. O plugin só injeta quando a sua assinatura está **habilitada** (verificado no servidor e cacheado).

## Requisitos

- Uma conta Proteside e a sua chave pública do SDK (`pk_live_` + 32 caracteres hexadecimais), em
  **Dashboard → Configurações → Páginas e Domínios**. Ainda não tem? Veja <https://app.proteside.com/plans>.
- WooCommerce ativo (sem ele o plugin ainda funciona para a página de login e URLs personalizadas).

## Instalação

1. Instale e ative o WooCommerce.
2. Envie a pasta `proteside-for-woocommerce` para `wp-content/plugins/` (ou instale o zip) e ative.
3. Vá em **WooCommerce → Proteside**.
4. Cole a sua chave do SDK e clique em **Salvar alterações**. O plugin valida na hora e mostra o status
   da conexão.
5. Mantenha as páginas padrão ou ajuste. Pronto.
6. Verifique: abra o seu checkout e rode `Proteside.getStatus()` no console do navegador —
   `installationOrderValid` precisa ser `true`.

## Configuração

### Status da conexão
Ativo · Período de carência · Suspenso · Inativo · Chave inválida · Erro de conexão · Ainda não verificado.
**Verificar status** revalida sob demanda (e atualiza as regras inline).

### Onde carregar a proteção
Detecção pelas conditional tags do WooCommerce (funciona com slugs traduzidos/personalizados e com o
checkout clássico ou em blocos), nunca por URL:

| Alvo | Padrão | Mecanismo |
| --- | --- | --- |
| Checkout (todas as etapas) | ligado | `is_checkout()` / bloco `woocommerce/checkout` |
| Página de pagamento do pedido | ligado | `is_wc_endpoint_url( 'order-pay' )` |
| Confirmação do pedido (obrigado) | ligado | `is_order_received_page()` |
| Carrinho | desligado | `is_cart()` / bloco `woocommerce/cart` |
| Loja e páginas de produto | desligado | `is_shop()`, `is_product()`, categorias, tags |
| Minha conta | desligado | `is_account_page()` |
| Página de login | desligado | `wp-login.php` (`login_head`) |
| Loja inteira | desligado | qualquer página WooCommerce |
| Padrões de URL personalizados | — | um por linha, `*` como curinga, casado contra o path |

### Opções
- **Canal de release** — *Seguir o dashboard (recomendado)* usa o `channel` informado por
  `GET /api/sdk/config`; *stable* → `/v1/shield.js` (cache CDN 1 h); *latest* → `/v1/latest/shield.js`
  (cache 5 min). Não existem URLs com versão.
- **Embutir regras de bloqueio na página (config inline)** — ligado por padrão. As suas regras ativas e
  os containers GTM permitidos são copiados para o bootstrapper como
  `window.__PROTE_INLINE__={"rules":[…],"gtm":[…]};` **dentro do mesmo `<script>`**, para que o bloqueio
  comece desde o primeiro byte. Atualizado em cada verificação de status. Nada é emitido quando as duas
  listas estão vazias.
- **Verificar status a cada** — 6 / 12 (padrão) / 24 horas (WP-Cron).

### Avançado
- **Primeira posição estrita (output buffering)** — desligado por padrão. Quando ligado e a página
  qualifica, o plugin faz buffer da saída a partir de `template_redirect` e insere as duas tags logo
  após a abertura do `<head …>` (primeira ocorrência), antes de qualquer coisa que o tema ou um plugin
  imprima antes do `wp_head`. O caminho padrão `wp_head`/enqueue fica mudo nesse modo, sem duplicar nada.
- **Calibração (segundos)** — 10–120, só usada quando a configuração remota não pode ser carregada.

### Diagnóstico
Decisão da proteção, páginas alvo, versão do bootstrapper embutido, regras inline / containers GTM (e
quando foram atualizados), canal de release em uso + URL do shield, modo de injeção, hash CSP do script
inline exatamente como emitido, dica de verificação, última mensagem da API.

## Como funciona a decisão de habilitação

`GET /api/sdk/status` é chamado **só no servidor**: ao salvar a chave, no cron e em **Verificar status**.
Timeout de 5 s. Só HTTP 200 e 401 mudam a decisão:

| Última resposta definitiva | API agora | Injeta? |
| --- | --- | --- |
| `active` / `grace` | OK | sim (em grace, aviso de cobrança) |
| `suspended` / `inactive` / `invalid` | OK | não |
| nunca validou | indisponível | não (fail-closed) |
| `active`/`grace`, último sucesso ≤ 48 h | indisponível | sim (tolerância) |
| `active`/`grace`, último sucesso > 48 h | indisponível | não |

`domainMismatch: true` é só um aviso ("a chave pertence a outro domínio"); nunca bloqueia.

## Ordem de instalação

O bootstrapper registra quantos scripts rodaram antes dele. Se qualquer `<script>` (inline ou externo)
vier antes, o SDK emite `INSTALLATION_ORDER_WARNING` e `Proteside.getStatus().installationOrderValid`
fica `false`; a proteção continua, com cobertura parcial. `wp_head` prioridade 1 basta para a maioria dos
temas; caso contrário, ligue **Primeira posição estrita**. Nunca instale o Proteside via Google Tag
Manager — se a loja usa GTM, o Proteside vem **antes** dele.

Checkouts SPA: chame `Proteside.pageChanged(path)` quando a rota mudar.

## Content-Security-Policy

Se o seu site envia CSP:

- `script-src`: hash ou nonce para o bootstrapper inline (o `sha256-…` exato aparece em Diagnóstico;
  sem config inline é `sha256-t2ypUgwBPt6N82k2gXq5D5ZHIdxOXxhj6ZISJatVbg8=`) ou `'unsafe-inline'`,
  mais `https://cdn.proteside.com`;
- `connect-src`: `https://app.proteside.com`, `https://cdn.proteside.com` (o SDK calcula o hash dos scripts externos, inclusive o dele) e `'self'`.

## Serviços externos / dados enviados

| Quando | Endpoint | Dados |
| --- | --- | --- |
| Salvar chave, cron (6/12/24 h), Verificar status | `GET https://app.proteside.com/api/sdk/status` | chave do SDK, URL da loja (`site`), `platform=woocommerce`, `version` do plugin; User-Agent `Proteside-WooCommerce/<versão>; <site>` |
| Mesmo ciclo, quando habilitado | `GET https://app.proteside.com/api/sdk/config` | chave do SDK — retorna regras ativas, containers GTM permitidos, canal |
| Navegador do visitante, páginas selecionadas | `https://cdn.proteside.com/v1/shield.js` (ou `/v1/latest/`) | download do SDK; o SDK então envia telemetria de segurança para `https://app.proteside.com/api/sdk/events` |

O plugin em si não envia dados pessoais nem de visitantes. A chave `pk_` é pública por design; o plugin
não guarda segredo nenhum. Termos: <https://proteside.com/termos> · Privacidade: <https://proteside.com/privacidade>.
Como dono da loja, você é responsável por informar os visitantes conforme a LGPD / GDPR.

## Limitações

- Sem selo: o SDK não renderiza mais selo. Copie o snippet estático do selo do seu dashboard
  (Configurações → Loja) para o tema, se quiser.
- O modo estrito depende do output buffering do PHP; um plugin que descarte ou esvazie buffers antes da
  hora pode anulá-lo (o caminho padrão volta a valer na próxima requisição).
- Padrões de URL personalizados só olham o path da requisição; não enxergam estado do WooCommerce.

## Desenvolvimento

```bash
# run from the package root (the installable plugin lives in proteside-for-woocommerce/)
php -l proteside-for-woocommerce/includes/*.php proteside-for-woocommerce/proteside-for-woocommerce.php proteside-for-woocommerce/uninstall.php
php tests/snippet-test.php && php tests/license-test.php && php tests/injector-test.php && php tests/settings-test.php
python3 tools/make-pot.py                    # regenera translations/*.pot
msgfmt --check -o /dev/null translations/proteside-for-woocommerce-pt_BR.po   # valida uma tradução
node --check proteside-for-woocommerce/assets/js/admin.js
```

As traduções não vão dentro do plugin: o WordPress.org entrega os pacotes de idioma pelo
translate.wordpress.org. Os `translations/*.po` (pt_BR, es_ES) são a fonte para importar lá depois que o
plugin for publicado.

O código segue os WordPress coding standards (tabs, condições Yoda, escaping, nonces, verificação de
capabilities) e permanece compatível com PHP 7.4.

## FAQ

**A minha chave do SDK é secreta?** Não — ela é pública e já aparece no seu HTML.

**Deixa a loja lenta?** Nenhuma chamada ao Proteside acontece na renderização da página; tudo é
cacheado e atualizado pelo WP-Cron. O `shield.js` é async; o bootstrapper tem ~4 KB inline.

**E se a assinatura vencer?** A próxima verificação interrompe a injeção. No período de carência a
proteção continua carregando e o admin mostra um lembrete.

## Suporte

<team@proteside.com> · Documentação: <https://docs.proteside.com> · Dashboard: <https://app.proteside.com>
