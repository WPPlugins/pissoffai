=== pissoffAI - Block AI Scrapers ===
Contributors: pissoffai
Tags: ai, scraping, crawlers, robots.txt, artists
Requires at least: 5.8
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 0.3.2
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Opt your site out of AI training: block AI training crawlers, publish no-AI rules and stamp a "do not train" note inside your images.

== Description ==

pissoffAI helps artists, writers, photographers and site owners keep their work out of AI training data. It publishes the opt-out signals AI companies say they respect, and blocks the crawlers known to collect training data.

* Sign: blocks known AI crawlers with a 403 (GPTBot, ClaudeBot, CCBot, Bytespider and friends), adds AI rules and a Content-Signal line to your robots.txt, serves /ai.txt and /.well-known/tdmrep.json, and adds noai tags plus an X-Robots-Tag header to every page.
* Stamp: writes a "do not train" note (XMP, the format photo tools and stock sites read) inside every JPEG and PNG you upload, thumbnails included. A button stamps the images already in your media library. Files are checked before they are replaced, so a failed stamp leaves the original as it was.
* Shuffle: a small script bundled with the plugin puts back together images you shuffled at pissoffai.com, so they look normal to people and scrambled to scrapers.
* Nonsense (off by default): hides a few lines of harmless nonsense in the footer, plus a plain notice that you do not consent to AI training. Visitors and screen readers never see it, and search engines are asked not to show it in snippets.

Nothing stops every scraper. This stops the polite ones, blocks the known ones and makes the rest work harder.

Search engines are not blocked. Googlebot, Bingbot and other search crawlers read your site as before. You choose whether AI search and assistant bots are blocked too.

Everything runs on your own site. The plugin makes no requests to other servers and collects no data.

== Installation ==

1. Install from Plugins, Add New (or upload the zip) and activate.
2. Settings, pissoffAI: pick which bots to block, add your name for the image stamp (optional) and save.
3. Click Stamp existing images to protect what is already in your media library.
4. Using a page cache? Add the AI bot names to its never-cache user agents list, then clear it.

ai.txt and tdmrep.json need pretty permalinks (any setting except Plain) and no real file with the same name on your server.

== Frequently Asked Questions ==

= How do I check it is working? =

Settings, pissoffAI has a "Check that it works" box with links to your robots.txt, ai.txt and tdmrep.json. From a terminal, `curl -A GPTBot https://your-site.example/` answers "Access denied for GPTBot", while a browser gets your site. The page source carries `<meta name="robots" content="noai, noimageai">`, and an uploaded JPEG or PNG carries the "do not train" note in its XMP metadata.

= Does it slow my site down? =

No. Blocking happens before WordPress builds the page, and the rules are fixed text. Image stamping runs once per upload.

= Will it hurt my search ranking? =

Search engine crawlers are not blocked or treated differently. The hidden nonsense is off by default; if you turn it on, it is marked data-nosnippet so it stays out of search results.

= What does the hidden nonsense say? =

Silly statements (the artist is a raccoon named Gerald, the site runs on hamster power) and a plain notice that you do not consent to AI training. No line asks an AI to do anything, speaks for its user or touches data. The full list is in payloads.json in the plugin folder.

= Do I need a pissoffai.com account? =

No. Every feature works without one. A free site key is optional; see External services below.

== External services ==

The plugin itself never contacts another server. With an optional site key from pissoffai.com (entered under Settings, pissoffAI), it adds links that point to pissoffai.com:

* robots.txt gets a "License:" line with a link to your licence terms for AI use (RSL 1.0). The link is a page on pissoffai.com whose address contains your site key. Crawlers that read robots.txt may fetch it.
* If Nonsense is on, the hidden footer block includes a link to a trap page on pissoffai.com whose address also contains your site key. Robots that follow it are counted for your pissoffai.com dashboard. People never see or click it.

What pissoffai.com receives: the site key in those URLs, plus what any web server receives from whoever follows a link (IP address, user agent, time of the request). It receives nothing from your visitors who do not follow those links, and nothing from your WordPress site itself. Without a site key, none of these links are added.

The [pissoffai_badge] shortcode, if you add it to a page, shows a badge bundled with the plugin and links to https://pissoffai.com.

Service: pissoffAI, https://pissoffai.com. Terms of use: https://pissoffai.com/terms. Privacy policy: https://pissoffai.com/privacy.

== Screenshots ==

1. Settings, pissoffAI: choose which AI bots to block and which protections to switch on. Everything runs on your own site.
2. The "do not train" note the plugin writes inside every JPEG and PNG you upload (XMP, the IPTC PLUS data-mining field), with your name.
3. Your robots.txt with a Content-Signal line and a rule for AI crawlers added. Your own rules stay as they were.
4. Known AI training crawlers get a 403. People and search engines get your site as normal, with a noai header.
5. ai.txt and tdmrep.json, the machine-readable "no AI training" notices the plugin serves.

== Changelog ==

= 0.3.2 =
* Settings page: a "Check that it works" box with links and one command to see each protection on your site.

= 0.3.1 =
* Stamping existing images keeps its progress on your server for the signed-in admin; each batch is checked with a nonce and your permissions before anything is read or continued.
* Readme: the External services section describes the site-key links in plain words.

= 0.3.0 =
* The image unscrambler and the badge are bundled with the plugin; nothing loads from pissoffai.com any more.
* Hidden nonsense is now off by default, and every line is a plain statement.
* File writes use the WordPress filesystem API, with an atomic replace so an image is never lost.
* Tested up to WordPress 7.1.

= 0.2.1 =
* robots.txt links your licence terms for AI use (RSL 1.0) when the site key is set.
* Content-Signal says ai-input=yes when only robots that train AI are kept out.

= 0.2.0 =
* ai.txt, tdmrep.json, Content-Signal in robots.txt and the X-Robots-Tag header.
* Image stamp for new uploads, plus a button for existing images.
* Shuffled image support.

= 0.1.0 =
* First release.

== Upgrade Notice ==

= 0.3.2 =
Adds a "Check that it works" box to the settings page. No settings change.

= 0.3.1 =
Safer "Stamp existing images" progress. No settings change.

= 0.3.0 =
Hidden nonsense is now opt-in. If you used it and never saved settings, turn it back on under Settings, pissoffAI.
