=== FFAS SEO Auto AI ===
Contributors: fernandofas2909
Tags: seo audit, ai seo, meta description, seo keywords, pagespeed
Requires at least: 5.8
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Audit your WordPress site, edit page and post metadata, and use AI-assisted proposals to fill SEO gaps.

== Description ==

FFAS SEO Auto AI scans public WordPress content for common technical and on-page SEO gaps, presents the findings in an audit dashboard and can generate administrator-reviewed proposals through a selected AI provider.

The audit inspects published site URLs, metadata, headings, links, images and selected WordPress configuration. Optional PageSpeed Insights integration adds performance data when an administrator provides an API key. Reports can be exported for later review.

Page and post editor controls allow administrators to enter a meta description, keywords and index/follow choices. The block editor can request AI proposals for descriptions and keywords. The Classic Editor provides manual fields. AI output is never published automatically; the administrator must review and apply it.

The metadata importer can preview and import supported values from selected SEO plugins, with batch processing and rollback support. Back up the database before importing or overwriting existing metadata.

AI access is optional. Local Ollama can be used without sending prompts to a hosted provider. Hosted-provider requests and policies are described below.

== Installation ==

1. Install the ZIP through Plugins > Add New.
2. Activate the plugin.
3. Open **FFAS SEO Auto AI** and review the crawl and PageSpeed settings.
4. Run an audit and inspect the findings.
5. Configure an AI provider only if AI proposals are required.
6. Review every proposal before applying it to a page or post.

To migrate metadata, open FFAS SEO Auto AI > Import metadata. Choose Yoast SEO, Rank Math, All in One SEO or SEOPress, select content types and preview the matches. Deactivate the source plugin before importing. The panel can resume a batch and undo the last completed import.

Export / Import transfers audit preferences and the selected AI provider, model and language. Enter credentials and custom endpoints separately on the destination site.

== External services ==

A manual audit requests public pages, sitemaps and linked resources to check their responses. Third-party asset hosts may receive HTTP requests for resources embedded on the site. To use a remote custom AI endpoint, review its operator’s terms and privacy policy before configuring it. Local Ollama runs on the configured server.

= Google PageSpeed Insights (optional) =

When configured, the homepage URL is sent to `https://www.googleapis.com/pagespeedonline/v5/runPagespeed`. Terms: https://developers.google.com/terms Privacy: https://policies.google.com/privacy

= AI providers (optional) =

Administrators may choose Ollama, Google Gemini, GroqCloud, OpenRouter, OpenAI, Claude by Anthropic, or a custom OpenAI-compatible endpoint. Clicking Generate sends instructions, the selected title, URL, excerpt, current metadata and relevant text to the chosen endpoint. In the editor this can include unpublished or unsaved text. Image proposals can include image URLs and surrounding text. Testing a connection sends a test prompt. API credentials are sent only to the selected provider. Provider accounts, quotas, terms, privacy policies, and charges are controlled by that provider. AI output is presented as a proposal and is never applied without administrator approval.

The Claude entry under Free requires unused API credits on your Anthropic account. The Paid entry uses normal API billing. Claude Free and Pro chat subscriptions do not include API usage. An Anthropic API key is required.

Provider policies:

* Google Gemini: Terms https://ai.google.dev/gemini-api/terms Privacy https://policies.google.com/privacy
* GroqCloud: Terms https://groq.com/terms-of-use/ Privacy https://groq.com/privacy-policy/
* OpenRouter: Terms https://openrouter.ai/terms Privacy https://openrouter.ai/privacy
* OpenAI: Terms https://openai.com/policies/terms-of-use/ Privacy https://openai.com/policies/privacy-policy/
* Anthropic: Commercial Terms https://www.anthropic.com/legal/commercial-terms Privacy https://www.anthropic.com/legal/privacy

== Third-party resources ==

Chart.js 4.5.1 is distributed under the MIT license. License: assets/chart-LICENSE.txt. Source and build instructions: https://github.com/chartjs/Chart.js/tree/v4.5.1

== Changelog ==

= 1.0.1 =
* Connected the standalone metadata importer and rollback workflow.
* Restricted settings transfer to configuration and clarified external requests.

= 1.0.0 =
* Initial standalone release.
* Added scoped settings export and import.
* Added Claude by Anthropic to both trial-credit and paid provider lists.
* Added block-editor and Classic Editor fields for per-page meta descriptions and keywords.
* Added in-editor AI proposals for meta descriptions and keywords.
* Documented the difference between Claude chat plans and Anthropic API access.
