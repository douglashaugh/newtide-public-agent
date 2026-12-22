=== NewTide Public Agent ===
Contributors: newtide
Tags: agent, chat, ai, support, embed
Requires at least: 6.4
Tested up to: 7.1
Requires PHP: 8.1
Stable tag: 0.19.7
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Embed a published NewTide / Agent Harbor public agent on your WordPress site via a shortcode or block. A thin, secure client for the Public Agent Gateway.

== Description ==

NewTide Public Agent puts one published agent (support chat, guided browsing, sales-inquiry response) on your site. Add it with the `[newtide_agent]` shortcode or the **NewTide Agent** block.

It is a **thin client**. The Public Agent Gateway owns identity, safety, rate-limiting, prompt-injection defense, and cost control. The plugin renders the chat UI and relays messages through a **same-origin, nonce-authenticated proxy**, so the gateway credential is used server-side only and **never reaches the browser**.

**Features**

* Shortcode and Gutenberg block, with per-placement overrides (agent, greeting, label, position, accent).
* Agent-powered site search: the search box becomes a question box. A direct answer with figures, source cards linking to the pages it drew on, three related questions, and the classic matching pages beside it. Replaces the theme's search results page, or place it anywhere with `[newtide_search]`. Answers are kept for a configurable window, and a good answer can be saved as a page.
* Server-side REST proxy (`/wp-json/npa/v1/message`) — the credential never leaves your server.
* Admin screen with tabs: Agent, Appearance, Behavior, Search, Site knowledge, Additional Agents, Conversations, Publishing, Service Status, Tests.
* Durable usage history (metadata only — no message content), powering a status panel and a courtesy daily budget cap.
* Accessible widget: keyboard-operable, focus management, screen-reader announcements, respects reduced motion.
* Built to run fully against a deterministic mock, so it works before your gateway is live.

== Installation ==

1. Upload the plugin to `wp-content/plugins/newtide-public-agent` and activate it.
2. Preferred: add your gateway credential to `wp-config.php`:
   `define( 'NPA_GATEWAY_KEY', 'your-key' );`
3. In **NewTide Agent → Agent**, set the gateway base URL and choose (or enter) your published agent ID. Click **Test connection**.
4. Place the widget with the `[newtide_agent]` shortcode or the **NewTide Agent** block.

Until a gateway URL and credential are configured, the plugin runs against a built-in mock so you can preview the experience.

== Configuration constants ==

Define these in `wp-config.php`:

* `NPA_GATEWAY_KEY` — gateway credential for Proxy mode (preferred; never stored in the database).
* `NPA_GATEWAY_BASE_URL` — overrides the Proxy-mode base URL set in the admin.
* `NPA_PUBLIC_KEY` — publishable `pk_` key for Embed mode (overrides the admin field).
* `NPA_PLATFORM_URL` — RisingTide host for Embed mode; defaults to production (`https://ai.newtide.ai`). Set to `https://uat-ai.newtide.ai` only for internal NewTide testing.
* `NPA_HTTP_TIMEOUT` — request timeout in seconds (default 15).
* `NPA_LOG_ENABLED` — force call logging on or off.
* `NPA_FORCE_MOCK` — force the mock client (useful on staging).

== External services ==

This plugin relies on external services. Which ones depends on the connection mode you choose on the **Agent** tab.

**Proxy mode — the NewTide Public Agent Gateway**

The plugin connects to the Public Agent Gateway to obtain agent replies. When a visitor sends a message, the plugin transmits, from your server:

* the visitor's message text;
* an opaque conversation ID used to thread the exchange;
* page context: the page URL, page title, and locale;
* metadata: a source tag, the plugin version, and your site host.

Data is sent only when a visitor interacts with the widget. The gateway credential is sent as an authorization header from your server and is never exposed to the browser. By default the plugin stores only call **metadata** (timestamps, latency, status, token counts) — never message content. **Store transcripts** is an explicit opt-in that persists what visitors type and what the agent replies; it is off unless you turn it on, bounded by a retention window, and purged daily.

**Embed mode — RisingTide's agent widget (`agent-embed.js`)**

In Embed mode the plugin does not proxy messages. Instead it adds a `<script>` tag to your pages that loads `agent-embed.js` from the platform host you configure — by default `https://ai.newtide.ai`. That script is served by NewTide, runs in the visitor's browser, and renders the chat itself, so the conversation goes directly from the visitor to the platform without passing through your server. Your publishable `pk_` key is included in the tag; it is designed to be public and is restricted by the allowed-origins list you set when creating it.

The script is loaded on any page where the widget is enabled and permitted to appear, whether or not a visitor interacts with it. What the platform collects once the widget is in use is governed by NewTide's own terms and privacy policy, not by this plugin.

Service URLs: `https://ai.newtide.ai` (production) — or the Platform URL / Gateway base URL you configure.
Terms and privacy policy: https://newtide.ai

Confirm the provider's terms and privacy policy before enabling on a production or EU-facing site.

== Frequently Asked Questions ==

= Is my gateway key exposed to visitors? =
No. The browser talks only to your site's own REST proxy; the credential is added server-side. Prefer defining `NPA_GATEWAY_KEY` in `wp-config.php` so it never touches the database.

= Does it store conversations? =
Only if you ask it to. By default it stores call metadata alone — no message content. Turning on **Store transcripts** (Agent tab) persists both sides of each exchange for a retention window you set, after which a daily job deletes them. Service Status shows how much is held, how old the oldest record is, and when the next purge runs, and offers one-click purge and delete-all. Uninstalling drops the table.

Storing transcripts means holding visitor-authored content, which may be personal data. Turn it on only with a lawful basis and a privacy notice that covers it.

= Can I use it before the gateway is ready? =
Yes. Without a configured URL and credential the plugin runs against a deterministic mock, so you can build and preview the widget.

= How does agent search work, and what does it cost? =
A visitor's search goes to the agent as one message, prefaced with a brief that says it is a search and asks for a direct answer, findings with figures, links to this site's pages, and three related questions. The plugin turns the links into source cards and the related questions into follow-up chips, and lists the pages WordPress search finds beside the answer. The same question asked again within the "Keep answers for" window (six hours by default) is served from the kept answer without calling the agent, and a question an administrator has saved and published as an Answer page is served from that page. Each agent-answered search is one turn, under the same throttle and daily cap as the chat. Service Status counts searches; to see what visitors ask most, switch on the log of search terms (Search → Search terms), which keeps their words for 30 days. It is off by default. The results page is never indexed by search engines; published Answer pages are.

= Does the plugin prevent abuse or control cost? =
Those are enforced by the gateway. The plugin offers an optional courtesy daily cap and a per-request throttle, but the authoritative controls live gateway-side.

== Screenshots ==

1. Home — the setup checklist, with each step linking to the tab that satisfies it.
2. Agent — connection mode, publishable key, placement, and which pages the chat appears on.
3. Appearance — launcher shape, size, colour and icon plus all the widget's wording, with a live preview that updates as you type.
4. Additional Agents — route a different agent to specific pages, no shortcode required.
5. Service Status — usage over the last 14 days, health roll-up, and transcript retention.
6. Tests — the built-in battery, run from the admin, against fixtures and the mock gateway.
7. The chat widget on the front end.

== Changelog ==

= 0.19.7 =
**Crawlers stop using up agent answers.**

* **The search page waits for a person** — it used to ask the agent as soon as
  it opened, so a crawler that followed an example question cost an answer even
  when it passed for an ordinary browser. It now asks at once when somebody
  clicked or searched on the site to get there. Otherwise it waits for the first
  movement, tap or key, or a press of "Get the answer". A kept or published
  answer still shows straight away.
* **robots.txt** — while the agent answers the site's search, crawlers are asked
  not to open search results.
* **Chat** — a crawler that says it is one cannot use the chat either.
* Service Status shows how many search pages were opened with nobody there.

= 0.19.6 =
**The agent finds pages that use other words, and pages other plugins write.**

* **Close matches** — WordPress search wants every word on the page, so
  "conference in February" missed an event that calls itself a convention, and
  the agent could say there was none. When few pages hold every word, Site
  knowledge now adds the closest ones and tells the agent which words each does
  not contain. A page's type and categories count as its words.
* **Pages made only of shortcodes** — a plan comparison or price page that
  another plugin writes when it is opened looked empty to the agent. It is now
  read as a visitor who is not signed in sees it. Pages with text of their own
  are read as before, and their shortcodes are still not run.
* **Updated dates** — the agent is told when a page was last updated, not only
  when it was published, so it no longer calls a current page old.
* Table cells no longer run together in the text the agent reads.
* Developers: return false from `npa_read_generated_page` to leave a generated
  page unread.

= 0.19.5 =
**The agent finds what is deep in a page.**

* **Search excerpts show the passage that matched** — Site knowledge gave the
  agent only the first 400 characters of each page it found. A product or system
  named further down stayed hidden, and the agent could say the site did not
  mention it. It now gets the opening and the text around the match.
* **Words, not letters** — a search for "SAP" also finds "disappear" in
  WordPress. Pages holding the word itself now come first.
* **Tidier search answers** — notes such as "Let me try a broader search" are
  dropped even when they run into the answer, and a closing "[Source: …]" line in
  brackets becomes a source card.

= 0.19.4 =
**Better matching pages beside a search answer.**

* **Ranked by fit** — pages were ordered only by how many of the question's
  words they shared. A word few pages use now counts for more than one they all
  use, a title for more than the text, and the site's own name for almost
  nothing. A page whose title is the search comes first.
* **Questions with one telling word find pages** — "Where are your offices?"
  listed none. Word forms are matched too: "offices" finds "office", "pricing"
  finds "prices".
* **Entries from other plugins are ranked with the pages** — they were always
  listed first, however loosely they matched. One that shares no word with a
  question, or only a common one, is left out.
* Developers: `npa_search_matches` now receives the question's words rarest
  first, runs a second time with only the rarest, and its entries are put in
  order afterwards. `'keep' => true` on an entry puts it first and keeps it.

= 0.19.3 =
**Crawlers no longer cost agent turns, and a visitor who leaves is no longer
reported as a failure.**

* **Searches by crawlers are not sent to the agent** — a search is answered on
  arrival, so a crawler that followed an example question cost an agent turn
  and filled the figures. Crawlers now get the matching pages, and a kept or
  published answer when there is one. They are recognised by their user agent,
  or by reusing a reference a real browser would never repeat. Service Status
  shows how many were turned away and leaves them out of the search counts.
  Developers: the `npa_is_crawler` filter changes who counts as one.
* **Leaving is not failing** — a visitor who moved to another page before the
  reply finished was counted as a failed turn and blamed on the host. Those
  turns now read "Answered, but the visitor had already left". Turns already
  recorded are corrected where the browser stopped waiting within two seconds.
* **Site knowledge says when an agent has connected** — Service Status went on
  saying "no agent has connected yet" until the agent read its first page.
* **Tidier search answers** — some models open with working notes ("I'll search
  the site for…"), which became the headline of the results page, or close with
  a "Source:" line, which stopped the related questions becoming buttons. The
  notes are dropped, the line becomes a source card, and the agent is asked for
  neither.
* Example and related questions on the search page are marked `nofollow`.

= 0.19.2 =
**Search privacy fixes, and page-builder sites the agent can read.** An
update worth taking promptly if visitors use "Continue in chat" under search
answers.

* **Each visitor continues their own conversation** — a kept answer carried
  the conversation of whoever asked first, so "Continue in chat" could put
  several visitors in one conversation, and the agent could draw on what one
  said when answering another. Everyone now gets a conversation of their own,
  starting with the question and answer on their screen. Answers kept before
  the update are dropped.
* **Search terms are logged only if you ask** — the log of what visitors
  search for was on by default. It is now off, and this update switches it off
  on existing sites, because a stored "on" could not be told from the old
  default. Turn it back on under Search → Search terms. Searches are counted
  either way, and terms already logged age out within 30 days.
* **Edited answers are served as edited** — correcting a published Answer
  changed the page but not what search showed, which stayed the agent's
  original words. Search now serves the page as it reads, sources included.
* **"Clear kept answers" works on every host** — where WordPress keeps
  temporary data in an object cache (WordPress.com and Pressable among them)
  the count read zero and there was nothing to press.
* **Site knowledge reads Divi pages** — the agent received layout code mixed
  into the text of pages built with Divi, and on some requests could have
  received nothing. It now gets the words and headings alone, as do the
  matching pages beside a search answer. Also covers WPBakery, Avada and
  Enfold; the `npa_builder_shortcode_prefixes` filter adds others.
* Turn diagnostics no longer says "1 times helpful", and a chart in an answer
  saved as a page keeps its data intact.

= 0.19.1 =
**Matching pages for questions.** WordPress search wants every word of the
query in one page, and a question rarely obliges: "Where does Phoenix get its
gasoline" listed nothing beside the answer, while "Phoenix" and "gasoline"
each find pages. When the strict search comes back with fewer than three
pages, the question's telling words are now searched one by one and the
pages that share more of them come first. Plugins listening on
`npa_search_matches` receive those words as a third argument, so a directory
can match names a word at a time too.

= 0.19.0 =
**Search that answers.** The site's search box used to hand back a list of
posts that happened to contain the words. Now the agent reads the question,
and the visitor gets an answer: the direct answer first, the findings behind
it with figures and dates, a chart when a series is involved, source cards
linking to the pages on this site it drew on, and three related questions to
ask next. The classic list of matching pages sits beside it, there at once and
there to stay if the agent is slow or down.

* **Replaces the theme's search results page** — every search box on the site
  already sends visitors to `?s=`, and that page is now the agent's. Nothing
  in the theme changes. Switch it off under Search → Site search and the
  theme's page comes back; `[newtide_search]` places the same block on any
  page either way. The theme's search runs as before until an agent is
  connected, so a fresh install never answers a visitor with an error.
* **Kept answers** — the same question, however spelt, asked again within six
  hours (Search → Keep answers for; 0 asks every time) is answered from the
  kept copy at once and costs nothing. Service Status counts them and can clear
  them; administrators see an "Ask again" link on a kept answer.
* **Published answers** — "Save as a page" under an answer creates a draft in
  the new Answers content type, titled with the question, sources attached.
  Once published, that question is answered from the page without the agent,
  and the page is what search engines index; the results page itself is
  noindex. A question asked often is a page worth publishing, and Service
  Status → Search lists the most-asked.
* **Continue in chat** — hands the question and answer to the chat widget on
  the page, so the next question can build on it. Thumbs under the answer go
  to Turn diagnostics like a chat reply's.
* **The search log** — Service Status → Search: searches this week, how they
  were answered (agent, kept, published, failed), typical answer time, and
  what visitors asked. Search terms are kept 30 days (switch off under Search
  → Search terms); counts are kept regardless.
* **For developers** — `npa_search_matches` adds entries to the matching pages
  (the energy plugin adds its explorer entities and glossary terms);
  `npa_search_source_hosts` names other hosts whose links count as sources;
  `npa_search_wrapper_class` and `npa_search_classes` add theme classes. The
  agent's brief is shown on the Search tab.
* A new test suite, Agent-powered search, covers the brief, the answer, the
  cache, published answers, the routes and the log.

= 0.18.0 =
**The agent knows which page the visitor is on, and visitors can say whether
the answer helped.** Until now a visitor on a market page asking "what
supplies this market?" got a question back, because the agent was never told
where they were — the widget sent the page, and the plugin only kept it for
diagnostics.

* **Page-aware answers** — each message now reaches the agent with a first
  line naming the page: "[Visitor is viewing: Midland rack market
  (https://…)]". On by default; switch it off under Behavior → Tell the agent
  the page. Add a line to the agent's instructions saying messages may begin
  this way. Transcripts still store the visitor's own words only.
* **Ask buttons** — any element on the site can open the chat with a ready
  question and hand the agent data the visitor would never type: add
  `data-npa-ask="What supplies this market?"` and, optionally,
  `data-npa-context="Terminals: 2 · Pipelines: Magellan · Band: sole source"`
  (up to 2,000 characters). Scripts can call `NewTideAgent.ask( question,
  { details: '…' } )`. The data arrives as a "[Page data: …]" line.
* **Answer feedback** — thumbs up and down under each reply. A thumbs-down
  asks, optionally, what was wrong. Ratings appear beside each turn under
  Service Status → Turn diagnostics, keyed by the reference the visitor sees,
  with a 7-day tally and the latest comments. Off under Behavior → Answer
  feedback. Kept 30 days; never message content.
* A new test suite, Page context and answer feedback, covers both.

= 0.17.0 =
**Replies appear as the agent writes them.** Turn diagnostics showed every
answer taking 16–28 seconds at the agent, with the visitor looking at typing
dots the whole time, and one in five cut off at the 30-second timeout just
before it would have finished.

* **Streaming** — with the Agent API connection, the reply now shows up word by
  word as soon as the agent starts writing, instead of all at once at the end.
  Charts appear once their data is complete. On by default; switch it off under
  Behavior → Stream replies. Other connections answer all at once, as before.
* **No more cut-offs for long answers** — while streaming, the agent timeout
  limits how long the agent may go *silent*, not how long the whole answer may
  take, so a long reply that keeps arriving is never cut short. The total is
  capped at three times the timeout (at least two minutes).
* **Kept alive behind proxies** — while the agent is looking things up, the
  site sends a small keep-alive every few seconds, so a host or CDN idle
  timeout does not close the connection mid-wait.
* **Agent timeout now defaults to 60 seconds.** A site still on the old default
  of 30 is moved to 60 on update; a value you chose yourself is left alone.
* **"Working on it…"** — after 8 seconds of waiting the chat says it is still
  working, and after 25 that questions needing data can take up to a minute,
  so a slow answer no longer looks like a stuck one. Screen readers hear it too.
* **Turn diagnostics** now shows how long the agent took to start writing
  ("First words") beside its total time — the split between the agent looking
  data up and the agent writing.

**Fixed**

* A message that failed with an error now records how long the visitor waited,
  instead of showing "—" under Visitor waited.
* If a streamed reply stops part-way, the part that arrived stays on screen
  above the error rather than disappearing.

= 0.16.1 =
**Turn diagnostics: find where a slow or failed message is being lost.** A
message crosses four hops — the visitor's browser to this site, this site to
the agent, the agent to its model, and the agent back into this site for site
knowledge. Until now a failure at any of them looked the same: the visitor saw
"Sorry, something went wrong" and, if the host cut the connection, the plugin
recorded nothing at all.

* **Service Status → Turn diagnostics** says in one line where turns are
  failing and what to do about it, counts failures by hop, and shows how long
  each hop takes (typical, slowest 5%, worst) over the last 7 days.
* **Recent turns** lists each message with its outcome, agent time, WordPress
  time, how long the visitor actually waited, and the site-knowledge calls made
  during it.
* **A reference on every error** — a visitor who sees an error also sees a short
  code, such as "Reference: 3f9a1c2e", that finds that exact message in Recent
  turns.
* **Traceable on the agent platform** — each call to the agent carries the same
  id as an X-Request-Id header, and the agent API's own request id is recorded
  beside it, so a slow turn here can be found in the platform's logs.
* **Nothing is lost silently** — a message is on record before the agent is
  called, so one the host kills mid-wait shows as "Dropped" instead of
  vanishing. When the browser gets a host's 502/504 page or gives up, it
  reports that back.
* **Agent timeout** is now a setting (Behavior), 10–120 seconds, default 30 as
  before. NPA_HTTP_TIMEOUT in wp-config.php still overrides it.
* The chat gives up after the agent timeout plus 45 seconds instead of waiting
  indefinitely.

Diagnostics record timings and outcomes only, never message content, and can be
switched off under Behavior → Turn diagnostics. Browser reports and site
knowledge timings are deleted after 30 days.

Fixed: running the Tests tab purged stored transcripts older than 30 days even
when the retention window was set longer. It now uses the site's own window.

= 0.16.0 =
**A roomier chat that grows with the conversation, answers with charts, and
can be copied out.** The panel used to open small and stop growing almost at
once, so visitors read it as a box locked at one size.

* **Grows with the conversation** — the chat opens 50% larger (530 x 314 px at
  the Standard size, from 354 x 208), gets taller as messages arrive up to the
  height of the screen, then widens a step at a time (33, 40 and 48rem) when an
  answer needs room. It never shrinks mid-conversation; New chat starts it
  compact again. Appearance → Grow with the conversation.
* **Conversation starters** — up to three questions, shown as cards under
  "Try asking" when the chat opens. Pick ones only this site can answer, such as
  "How have US crude inventories changed over the last few months?". They
  replace Suggested prompts; an older list keeps its first three.
* **Charts in answers** — the agent can include a line chart (change over time)
  or a bar chart (comparing items), drawn in the chat with a hover readout and a
  Show data table. The agent has to know the format: Appearance → Charts → Copy
  instructions, then paste them into the agent on My Agents.
* **Copy** — a copy button under each answer copies that question and answer;
  Copy in the header copies the whole conversation. Pasted into an email or a
  document, lists, bold text and tables keep their formatting, and a chart
  arrives as a table of its data.
* **Powered by NewTide** now shows the NewTide logo, in a light or dark version
  to match the panel.
* **What's new** — this tab. After an update, a notice links here once.
* The **expand button** has gone from the chat header: growing replaces it.
  Dragging the corner still sets a visitor's own size; a plain click on it no
  longer does.
* The message box grows as a visitor types. Shift+Enter starts a new line.

Fixed: since 0.9.0, every code block in an answer showed as the word "FENCE0"
instead of the code.

Upgrading: the panel size presets are larger (Standard 33rem, Large 40rem,
Extra large 48rem), and sizes visitors saved in earlier versions are ignored
once, so they get the growing panel.

= 0.15.0 =
**A Site knowledge tab, so the agent can actually be connected.** 0.14.0 gave
the agent a way to read your site, but the address and key it needs were not
shown anywhere, so there was nothing to hand to whoever sets the agent up.

* **Connection details** — the server URL and key, each with a Copy button, plus
  a URL with the key built in for agent platforms that accept only a URL.
* **Create a new key** — if the key has been shared too widely. The old one stops
  working at once.
* **Activity today** — calls from your agent per tool, and when it last read
  anything. The Home checklist now completes this step only once an agent has
  actually connected, not merely when the switch is on.
* **A guide for agent builders**, generated for your site and downloadable as a
  file to send them: how to connect, how to test the connection, every tool with
  its arguments, recommended instructions for the agent, and what each error
  means. It never contains your key — send that separately.
* The on/off switch the 0.14.0 notes described now exists, on this tab.

Service Status no longer reports yesterday's calls as today's until the next one
arrives.

= 0.14.0 =
**The agent can read the pages on your site.** Until now it answered from
whatever the platform knew, not from what you publish — which reads as vague
rather than broken, so it rarely gets reported as a fault.

The plugin now serves your published content to your agent on request: what the
site publishes, a search across it, a page or post in full, and your taxonomy
terms. Nothing is hardcoded, so a site with products, events or any custom
content type exposes those too.

What it will and will not show:

* **Only what a logged-out visitor can already see** — published, non-password-
  protected, public content. Drafts, private pages and anything behind a
  password are never returned.
* **Read-only.** There is no path through this that can change anything on your
  site.
* **Protected by a key**, created automatically, which never appears in your
  pages. Requests without it are refused.
* **On by default**, because an agent that cannot read your site is the problem
  this solves. The Site knowledge tab switches it off; when off, the agent
  simply cannot read your pages.

Service Status reports it as "Site knowledge".

= 0.13.0 =
**Service Status now answers where conversations start.** The page a visitor was
reading when they opened the chat is recorded and listed, most popular first.

* **Where conversations start** — counted once per conversation, at the page it
  began on, so a visitor who keeps chatting while they browse is credited to
  where they first asked rather than wherever they drifted to.
* **Conversations, questions asked, questions per conversation** — messages
  alone cannot tell a hundred visitors asking once from one asking a hundred
  times.
* **Busiest hour** and **tokens used** in the same window.
* **What has been failing** — errors grouped by cause with a last-seen time,
  instead of only the most recent one.

Page addresses are stored without their query string. A URL can carry a token,
an email address or a session id, and the usage table holds no personal data.

This starts from now: conversations before this release have no page recorded.

= 0.12.1 =
**Conversation memory was not working in Agent API mode, and stored transcripts
were not grouped.** Both came from one condition: memory also required the older
transport, a rule written when that was the only one. On the Agent API — the one
connection mode that threads a conversation properly — no earlier turns were
ever sent, and no conversation id was created, so every stored message was filed
without one.

* Follow-up questions now carry the earlier turns to the agent, in every mode.
* Every reply carries a conversation id, so stored messages group into readable
  exchanges and an expanded row shows the conversation.
* Messages recorded before this release are still shown, marked "Ungrouped".
  They cannot be split back into separate exchanges, but nothing is lost.

If your agent has been forgetting what was said a moment earlier, this is why.

= 0.12.0 =
**Each additional agent can have its own audience.** "Who sees it" was a single
site-wide rule, so a page-targeted agent could not be restricted on its own —
which is exactly what an advanced or internal agent on a members-only page
needs.

* **Additional Agents → Who sees it** on every agent: everyone, logged-in only,
  logged-out only, or the site-wide setting.
* The default is the site-wide setting, so existing agents are unchanged.
* When a visitor is not the audience, that agent does not claim its pages and
  your site-wide agent appears there instead — subject to its own rules. A
  logged-out visitor on a members-only agent's page gets the public agent rather
  than no help at all.

= 0.11.2 =
**Conversations now expand in place, and the row link works.** Clicking a
conversation did nothing: the link was built against the wrong admin page, so it
navigated somewhere that does not exist.

* Select any row to read the whole conversation inline — no page change, no
  request, and no need to export a CSV to see what was said.
* The transcripts for a page are fetched in one query, so expanding is instant.
* A conversation named in the URL opens on load, so a shared link still works.

= 0.11.1 =
**Fixes settings that were invisible in Agent API mode.** Transcript storage,
retention, logging, the daily message cap and conversation memory all sat inside
the Agent tab's "Gateway settings" card, which only appears in Proxy mode — so
choosing Agent API hid them completely, and where they were visible they read as
settings for one connection mode. None of them are.

* They now live on **Behavior → Operation**, and apply to every connection mode.
* Nothing needs reconfiguring: the settings themselves are unchanged, only where
  they appear.

= 0.11.0 =
**A Conversations tab — you can now read what visitors asked.** Conversation
storage has existed for several releases with nowhere to read it, which made the
setting close to pointless: a site could hold a month of transcripts and show
only a row count.

* **Conversations tab** listing each conversation with its opening line, agent
  and message count; click through for the full exchange.
* **Search** matches the whole conversation a phrase appears in, not the single
  message, so the turns either side come with it.
* **Filter by agent** when more than one agent has been used.
* **Download CSV** of whatever the filters currently show.
* **Delete a single conversation** — for when a visitor asks you to remove what
  they typed.
* **Keep at most N conversations** (Agent tab), a second ceiling applied after
  the age limit. Whole conversations are removed, oldest first, never half an
  exchange. 0 means no limit.

Storage is still off by default and is still opt-in. Nothing was recorded while
it was switched off, and that history cannot be recovered. Stored messages are
stripped of markup when written and escaped when displayed, so a message can
never run as code in your admin.

= 0.10.0 =
**The chat panel can be resized.** It was a fixed 22rem wide, which is fine for
"we open at nine" and poor for a price table or a long answer.

* **Expand button** in the chat header — one click to a much larger panel, and
  back again.
* **Drag handle** on the panel's inner corner. It is also a real button, so it
  can be tabbed to and resized with the arrow keys.
* A visitor's chosen size is remembered on their own device, so they do not have
  to expand it again for the next question.
* **Appearance → Chat panel size** sets the size the chat opens at: Standard,
  Large, or Extra large. Start larger if your agent answers with tables.
* **Appearance → Resizing** switches the visitor controls off if you would
  rather fix the size.

The panel is still capped by the visitor's screen, so no setting, toggle or drag
can push it out of view. On phones, expanding fills the height, and the drag
handle is hidden where there is no pointer.

= 0.9.1 =
**The "Powered by NewTide" credit links to newtide.ai.** It opens in a new tab,
so a visitor mid-conversation is never navigated away from your site. The credit
can still be switched off entirely under Appearance, and the address is
filterable via `npa_powered_by_url` — returning an empty string renders it as
plain text.

= 0.9.0 =
**The agent's formatting now renders.** Replies arrive in Markdown — price
tables, bolded figures, bulleted findings — and the widget used to print the raw
asterisks and pipes. Tables, bold, italic, lists, headings, quotes, code and
links now render properly, in the widget and in the admin Test drive.

Rendering happens on the server, against an explicit allow-list of tags:

* Text is escaped before anything is parsed, so markup in a reply is inert text
  before rendering begins.
* Images, iframes, styles, scripts, event handlers and every unlisted attribute
  are excluded. A link keeps an http(s) address only, and carries
  `rel="nofollow noopener ugc"`.
* Other plugins cannot rewrite a reply on its way to the page.
* Ten hostile replies are fired at the renderer on every test run.

Charts remain unavailable: the agent's chart tool renders into NewTide's own
widget and its output is not carried by the API, so there is nothing for the
plugin to display. Embed mode still shows them.

= 0.8.5 =
**A refused key now says which of the three causes it is.** "Unauthorized" means
the key is wrong, the origin is not on its list, or the key belongs to a
different environment — and the response looks identical in all three cases. The
UAT and production addresses differ by four characters and the plugin defaults to
production, so a UAT key fails with a message that used to blame the origin.

* On a refusal, Test connection tries the known endpoints and the spellings of
  your own address, and names the combination that works.
* The refusal message names all three causes and shows the address in use.

= 0.8.4 =
**Test connection now finds the right origin for you.** The Agent API matches
the origin exactly, so `https://example.com`, `http://example.com` and the two
`www.` forms are four different entries and a key holds one of them. When a key
is refused, the plugin now retries the other spellings of your own address and
names the one that works.

* An address typed without `https://` is stored as https. WordPress's URL
  sanitizer treats a bare host as `http://`, which is a different origin and
  fails with nothing on screen to explain why.
* The Announced origin field always shows the exact string being sent.

= 0.8.3 =
**Fixes the Announced origin field not saving.** The Agent tab declares which
settings it is responsible for, so that saving one tab cannot clear another's.
The new field was not on that list, so it rendered, accepted a value, and
discarded it on save.

* Announced origin now saves.
* Added a test that fails if any field on the tab is not one the form saves.

= 0.8.2 =
**The origin announced to the Agent API can now be set.** The key's
allowed-origins check is an exact string match, so a key issued for
`www.example.com` rejects `example.com`. The plugin previously announced
whatever WordPress had as the site address, with no way to correct it short of
writing a PHP filter.

* New "Announced origin" field in Agent API mode. Leave it empty to announce
  this site's address, as before; set it when the key was issued for a different
  form of your address.
* Also settable as `NPA_AGENT_API_ORIGIN` in wp-config.php.
* A pasted page address is reduced to a bare origin on save, since a path or
  trailing slash silently fails the check.

= 0.8.1 =
**Fixes Agent API being impossible to select.** 0.8.0 added the mode everywhere
except the dropdown itself, so it validated, saved and ran but could not be
chosen in the admin. It is now the first option in Connection mode.

* Agent API appears in the Connection mode dropdown.
* Proxy-only fields (Gateway settings, the public-API notice) no longer show in
  Agent API mode when JavaScript is unavailable.
* Added a test that fails if a supported mode is ever missing from the dropdown
  again, or if the dropdown offers one that is not supported.

= 0.8.0 =
**New connection mode: Agent API.** NewTide's documented, OpenAI-compatible
endpoint, and the best option available.

* **Real conversations.** Earlier turns are sent as turns, so the agent follows up
  properly. The older transports are single-turn, which the plugin works around by
  folding the transcript into one message — that workaround is not used in this
  mode, and neither is the caveat that came with it.
* **Token usage is recorded** for the first time, so Service Status reports what
  each conversation actually costs.
* The `wbk_` key is a **secret**: stored write-only, never written into your
  pages, and best defined as `NPA_AGENT_API_KEY` in `wp-config.php`. It is also
  tied to an allowed-origins list — the Agent tab shows the exact address your
  server announces, which must be on that list, matched exactly.
* Proxy and Embed are unchanged, so an existing site keeps working as it is.

= 0.7.6 =
* Fixes two front-end checks failing on any site that has a publishable key set —
  which is every configured site. Since 0.7.1 a page names its agent by a
  fingerprint of the key, but the tests still expected the older agent ID, so they
  passed wherever no key was configured and failed wherever one was. There is now
  a single definition of how a page names its agent, used by the widget, the relay
  and the tests alike, so the three cannot drift apart again.

= 0.7.5 =
* **Fixes "Run tests" failing on any site with Akismet installed** — which is most
  of them, since it ships with WordPress. One test fired WordPress's
  `script_loader_tag` filter with two arguments where WordPress itself passes
  three. Other plugins listen on that filter with the full signature, so Akismet's
  handler received two arguments, raised a fatal error, and stopped the whole run.
  The test now matches WordPress's own call.

= 0.7.4 =
* **"Run tests" now says what went wrong.** That button reported "Request failed,
  please try again" for an expired login, a PHP error and a run that was cut short
  alike — three different problems with three different fixes, all wearing the same
  message. It now reports the actual one: an expired session tells you to reload,
  a PHP error names the error, file and line, and anything else shows the server's
  response.
* The run itself is more robust: a longer time limit, since the battery makes real
  requests and writes to two tables, and any stray PHP output is captured and
  reported rather than being allowed to corrupt the response — which is one of the
  ways the old message appeared.

= 0.7.3 =
Service Status tidied:
* **The same three figures were on the page three times** — messages, error rate
  and average latency appeared in the analytics tiles, the health roll-up and the
  activity table. The tiles keep them; the health line now reports health ("Last
  12 calls succeeded", or the failure rate when there is one), and the activity
  card becomes **Connection**: whether this site can reach an agent, and what went
  wrong if it could not.
* **Busiest agents reads properly.** Calls through the main agent were recorded
  under whatever agent ID happened to be stored — a UUID, or a leftover — sitting
  beside additional agents shown by name. The main agent is now labelled as such.
* Running the tests no longer leaves rows behind. Test rows were identified by a
  sentinel agent ID, which stopped matching once calls recorded a display name,
  and matching on that name would have deleted real rows. Each suite now records
  where the table ended and removes only what it added — verified by counting
  rows either side of a run.

= 0.7.2 =
The Tests tab works again, and shows you the half that is about your site.
* **Fixed three failing checks**, all of them stale tests rather than broken
  behaviour: two written before Proxy mode moved onto the public agent API, and
  one before agents were selected by key.
* **The battery no longer depends on who runs it.** Its own calls were being
  withheld the way a visitor's are — correct behaviour, wrong context — so the
  result differed between an administrator and anything else. Suites now state
  the capability they need. They also clear the courtesy rate limit first, since
  their own requests counted against it and a second run inside the minute could
  fail on a limit the tests themselves had reached.
* **Results are split in two.** The suites that describe your setup — environment,
  agent API, message proxy, conversation memory, transcripts, widget, embed — are
  shown. The plugin's own internal checks are collapsed underneath. Everything
  still runs and still counts; twenty-one sanitiser assertions just should not
  bury the one line saying the agent is unreachable.

= 0.7.1 =
Additional Agents, brought in line with how agents are actually selected:
* **Each additional agent now takes its own publishable key.** The key is what
  decides which agent answers, so a row needs one of its own — the agent ID field
  and the per-row connection mode are gone, since neither selected anything.
* In Proxy mode the relay now calls with **that agent's key**, so a page-targeted
  agent genuinely answers as itself. The browser names a configured row by a
  fingerprint of its key, signed by this site, so it can only ever name an agent
  you have set up — never supply one.
* The tab now states the rules it follows: an agent listed here takes over on its
  pages **even when the main agent is set to all pages**, the main agent answers
  everywhere else, and if two rows list the same page the first wins. That was
  always the behaviour; now it is written down and covered by a test.

= 0.7.0 =
Admin tidy-up ahead of a client pilot. **No settings are lost** — everything moved
rather than went away, apart from one control that was actively harmful.

* **The General tab is gone.** Its wording — greeting, input placeholder,
  suggested prompts, error message — now lives on **Appearance**, beside the live
  preview that shows it. The launcher label was already on both tabs, which was
  the redundancy that prompted this. **Enable widget** moves to **Agent**, next to
  the placement and page rules it governs.
* **Agent takes General's place in the tab order**, so you connect an agent before
  styling it.
* **"Hide on these pages" is removed.** The Agent tab already chooses which pages
  the chat appears on, and two rules deciding the same thing could disagree with
  nothing on screen explaining which won. The suppression it applied is removed
  with it, so a previously saved list cannot keep hiding the widget from a control
  that is no longer there.

= 0.6.9 =
Publishing guide corrected — it was missing a required step:
* **Granting the bound user access is now its own step**, with the warning that
  binding a user in the key dialog grants that user nothing. They are two separate
  screens, and skipping the second produces a widget that appears, connects, and
  errors on every message. Covers ticking **Use** on the agent's Permissions tab
  and giving that user access to the files and data the agent reads.
* "Before you start" now lists needing a non-admin user account to bind to.
* The key dialog walkthrough matches the current UI: origins accept comma-separated
  values, and the traffic presets name their actual limits and what a 429 does.
* "If the chat won't answer" now describes the symptom people actually see —
  everything healthy except the answers — and points at Service Status and the
  RisingTide Playground as the way to separate permissions from a broken agent.

= 0.6.8 =
* Service Status now names the likely cause of an upstream failure. An agent that
  answers "Internal error." is almost always a permissions gap: a publishable key
  runs as the non-admin user it is bound to, and that user needs the agent's
  "use" permission plus access to every knowledge or data source it reads. A newly
  created agent does not inherit these. The plugin now says so at the point of
  failure instead of leaving it to the Publishing guide.

= 0.6.7 =
* Show agent details now names the agent and the key that produced the output.
  The results are meant to be compared between agents, and two runs were
  otherwise indistinguishable — easy to compare the same agent twice without
  noticing the key had not been swapped.

= 0.6.6 =
* The Agent tab no longer overwrites your stored agent ID with a placeholder.
  Some agents return no identifier at all from the API — it supplies display
  metadata only — and the plugin was substituting a stand-in, which made every
  row in Service Status attribute to it. The stored value is now left alone when
  no real ID is offered, and the panel says so.

= 0.6.5 =
* Adds **Show agent details** to the Agent tab (Proxy mode, diagnostic): the full
  response the API gives about the agent your key resolves to. When one agent
  answers and another returns an error under identical settings, comparing the two
  payloads is usually faster than guessing which of published state, permissions
  or tooling differs.

= 0.6.4 =
* The agent API reports agent-side failures *inside* a successful response — an
  `event: error` frame within an HTTP 200 — so the status code says nothing. The
  plugin read that as an empty stream and told administrators "no reply text",
  describing its own parser instead of the actual fault. It now surfaces the
  agent's own words, so Service Status shows what really failed.
* Visitors are unaffected: they still see only your error message.

= 0.6.3 =
Diagnostics for "Something went wrong reaching the assistant":
* Visitors still see only your error message — gateway internals must never reach
  the browser — but an administrator can now see what actually failed. Service
  Status shows the last upstream error with the API's own explanation, and the
  admin Test drive appends the detail inline.
* A reply that arrives empty now quotes the start of the response in that detail,
  so an error frame, an unfamiliar event name and a non-stream body can be told
  apart instead of all reading as "no reply text".

= 0.6.2 =
* Fixes "Origin not permitted for this API key" on a key whose allowed-origins
  list contains only your own site. The API takes two origin headers and does not
  document which one it checks against the key — and it evidently varies by key.
  The plugin now tries your site's address first, falls back to the platform
  address if that is refused, and remembers whichever the key accepts.
* When both are refused, the error now names both values it tried and tells you
  exactly what to add in RisingTide, instead of repeating "Origin not permitted"
  with nothing to act on.
* Test: a refused Origin is retried with the other candidate rather than failing.

= 0.6.1 =
* Fixes the chat panel's close button doing nothing. The widget hides the panel
  with the `hidden` property, but the stylesheet had no rule for it — and an
  author `display:` rule beats the browser's own `[hidden] { display: none }`
  whatever its specificity. The attribute was set and the panel stayed put. This
  has been broken since the first build; it only ever affected closing, because
  the panel is created and shown in the same step, so opening always looked fine.
  Pressing Escape was affected too and now works.
* Test: the stylesheet honours `hidden` on the chat panel.

= 0.6.0 =
**The agent can follow up.** Proxy mode now keeps short-lived conversation
context on your server, so "and who runs it?" works.

* The agent API is single-turn and ignores every threading field offered to it
  (measured across six request shapes — see the Conversation probe), so
  continuity is reconstructed here. The last **10 exchanges** are kept for **one
  hour** and replayed as context, under a hard character cap.
* History is held **server-side and never taken from the browser**. A
  browser-supplied transcript would let a visitor invent turns the agent never
  said; here the client can only add its own next message.
* Conversation ids are minted with UUID entropy and an id this site did not issue
  is never continued, so one visitor cannot reach another's conversation.
* The widget gains a **New chat** button, which clears the view and discards the
  stored conversation.
* On by default, and switchable off on the Agent tab — a chat that cannot follow
  up is the worse failure today. **Turn it off once the agent platform supports
  conversations itself**; this is a workaround, and it means earlier messages are
  replayed to the agent, so turns get longer and visitor text sits inside the
  prompt.
* Embed mode is unaffected: that widget is RisingTide's and has the same
  single-turn limitation, which only they can fix.

= 0.5.4 =
* Fixes the Conversation probe and the resolved-agent display not appearing. The
  Agent tab decided which Proxy route was in use with a looser test than the code
  that actually picks the client: a stored gateway credential on its own counted
  as a dedicated gateway and hid both sections, even though the site was using the
  public agent API regardless. The tab now asks exactly the same question the
  runtime does.
* A gateway credential that no code path can reach is now called out. A dedicated
  gateway needs all three of an API base URL, an agent ID and a credential before
  it takes over — and an earlier version of the Publishing guide wrongly told
  people to paste their pk_ key there, so a stray one is likely.
* The Agent tab no longer makes two identical calls to the agent API on every
  page load.

= 0.5.3 =
* Adds a **conversation probe** to the Agent tab (Proxy mode, diagnostic). The
  agent API takes a single message and its own embed widget sends nothing else,
  so each turn may arrive with no memory of the last. The probe asks the agent to
  remember a random code and then asks for it back, trying several request shapes
  — chatId, conversationId, sessionId, history[], messages[] — in case the server
  supports threading its client never uses. It makes real calls to your live
  agent, one shape at a time so a slow reply cannot time out the whole run.
* Connection-mode and publishable-key descriptions corrected: the key is used by
  both modes and is what selects the agent, and Proxy no longer claims to need a
  server-side gateway credential.

= 0.5.2 =
Gateway settings brought in line with how Proxy mode now works:
* **Agent** is no longer an editable field on the public API path — the key
  selects the agent, so the panel shows the one your key resolves to and says
  there is nothing to choose. It also carries that id forward on save, which
  clears a stale value; a wrong id did not affect replies but misattributed every
  row in the usage table and the busiest-agents chart. If the stored id differs,
  the panel says so before you save.
* **Gateway base URL** is now labelled advanced and states the address actually in
  use, derived from your Platform URL. Leave it blank unless NewTide gives you a
  dedicated endpoint.
* **Gateway credential** is marked advanced and explains that the public agent API
  authenticates with the publishable key, so most sites leave it empty.
* The **daily cap** description no longer claims abuse prevention happens at "the
  gateway"; it names the agent API and its retry behaviour.
* The setup checklist asks for a publishable key rather than an agent id whenever
  the key is what identifies the agent — which is both modes now.

= 0.5.1 =
* Fixes Proxy mode failing with "Origin header is required". The API needs two
  origin headers, not one: `X-Embed-Origin` carries your site (the allowed-origins
  check), while `Origin` carries the platform — in a browser it is set
  automatically to the embed iframe's own origin, and PHP sends none at all. The
  plugin now sends both, exactly as the browser does.
* Test: requests carry the API key and both origin headers.

= 0.5.0 =
**Proxy mode works.** It now relays through the public agent API — the same
service the embedded widget itself calls — so the plugin renders its own chat
widget and the Appearance and Behavior tabs apply again.

* Set Connection mode to Proxy with your publishable key and platform URL in
  place. No separate gateway credential is needed; the API host is derived from
  the platform URL (`ai.newtide.ai` → `ai-api.newtide.ai`).
* Your server sends this site's own address as the request origin, so the site
  URL must be in the key's allowed-origins list exactly as it is for Embed mode.
* Replies arrive as a stream and are reassembled server-side, so the widget shows
  the finished answer. Rate limiting is reported as "busy" rather than a generic
  error.
* Test connection in Proxy mode now genuinely validates the key *and* the origin,
  because the API checks both.

Note: this API is not yet formally documented by NewTide. It is what the embedded
widget calls, so it is the same service — confirm with the platform team before
relying on it in production. Conversation memory across turns is not yet proven
on this path.

= 0.4.1 =
* The built-in mock can no longer answer a real visitor. Proxy mode falls back to
  the mock when no gateway is configured, which is useful for previewing but meant
  a live site could tell visitors "Mock agent reply. You said: ..." in what looks
  like the company's own support chat. Administrators still see the mock when
  previewing; everyone else gets your configured error message.
* The Agent tab states plainly that Proxy mode requires a server-to-server agent
  API, and that the published public-agent path is an embedded page rather than
  such an API — so the mode cannot be made to work by configuration alone.
* Test: a visitor is never served a canned reply from the built-in mock.

= 0.4.0 =
The admin now tells the truth about which connection mode a setting belongs to.
Embed and Proxy share almost nothing, but every screen presented both at once.

* **Test connection** tests the mode you are actually in. In Embed mode it checks
  that a publishable key is set and that this server can fetch the widget loader
  from your platform URL — and says plainly that your key is validated in the
  visitor's browser, which no server-side check can reproduce. Previously it
  health-checked the gateway, which Embed never uses; with no gateway configured
  that meant it checked the built-in mock and reported "Connected", reading as
  confirmation the widget was live when nothing had been verified.
* In **Proxy** mode, a reply from the built-in mock now says so instead of
  reporting a successful connection.
* The **Agent** tab shows only the fields the selected mode uses. Publishable key
  and Platform URL appear for Embed; the gateway card appears for Proxy. The
  server renders the correct state, so it is right without JavaScript, and the
  panels switch as you change the mode.
* **Appearance** and **Behavior** carry a notice in Embed mode explaining that the
  embedded widget is styled in RisingTide — and, on Behavior, that the audience
  and page rules *do* still decide where it appears. This was the July review's
  main support-confusion warning.
* "Proxy-mode settings" is renamed "Gateway settings".

= 0.3.5 =
Important fix — the Tests tab could overwrite your live settings:
* Running the battery wrote fixture values into the real settings row and
  restored them at the end. If a run was cut short — a PHP timeout, a memory
  limit, a fatal, closing the tab — the restore never happened and the site was
  left running the fixture. On a production install this published the
  placeholder key `pk_embed_test_123` to real visitors, so the widget loaded and
  answered every message with "Invalid or revoked API key". Even a completed run
  left a window where a visitor could be served test configuration.
* Suites now present fixture settings through a filter and write nothing, so
  there is nothing to leave behind however the request ends. The runner clears
  the override after every suite in a `finally`, so one suite cannot leak into
  the next either.
* A new check asserts this directly: the override is visible to readers while
  the stored row underneath is byte-for-byte untouched.

If your widget is showing "Invalid or revoked API key", re-enter your publishable
key on the Agent tab and save — the stored value was replaced by the fixture.

= 0.3.4 =
Fixes to the Publishing guide, which gave instructions that could not work:
* The guide walks you through creating a publishable `pk_` key and then told you
  to put it in `NPA_GATEWAY_KEY` — the Proxy-mode server-side secret, a different
  credential entirely. Following it left Embed mode unconfigured and the widget
  silently absent. It now says to set Connection mode to Embed and paste the key
  into Publishable key (or `NPA_PUBLIC_KEY`), notes that the key selects the agent
  so no agent ID is needed, and carries a warning against the old advice.
* The connect step still assumed the widget needed a shortcode; it now explains
  that Floating placement covers every allowed page on its own.
* Allowed origins now says to match the origin exactly as browsers send it (list
  www and non-www if both resolve) and warns that a local development site is not
  a valid origin — test Embed on the real domain, or use Proxy mode locally.

= 0.3.3 =
Directory-submission readiness (no functional change to the widget):
* readme.txt: "Tested up to" raised to 7.1; External services now also documents
  Embed mode loading agent-embed.js from the platform host into the visitor's
  browser, which was previously undisclosed; Screenshots and Upgrade Notice
  sections added.
* The Environment suite understands both distributions. A GitHub build must have
  the bundled update checker present and registered; a WordPress.org build must
  NOT, because core owns updates for a hosted slug and two updaters filtering the
  same transient would compete.
* Adds build-wporg.sh, which produces the submission package from git archive.

= 0.3.2 =
* The launcher label can now be edited on the Appearance tab, beside the Pill /
  Bubble control that refers to it, and the live preview updates as you type.
  The setting already existed on the General tab as "Launcher label", but
  Appearance offered a shape called "Pill (label text)" and a preview showing
  that text with no field to change it — so the option read as missing. It is
  the same setting in both places; editing either one changes the launcher.

= 0.3.1 =
Fixes:
* The widget now actually appears in Proxy mode. Site-wide injection existed only
  for Embed mode, so a Proxy site with the widget enabled, placement set to
  "Floating bubble (site-wide)" and pages set to "All pages" rendered nothing at
  all unless a shortcode, block or additional agent placed it — while the admin
  offered an enable switch, a page scope and four launcher positions that all
  implied otherwise. Proxy + Floating now injects on every allowed page, honouring
  the same enable, audience, page-scope and exclusion gates as Embed.
* A page that already mounts the widget via shortcode or block no longer also
  gets the site-wide bubble.
* "Embed placement" is renamed "Placement" and its help text corrected: the
  setting governs both connection modes, not just Embed.

Tests:
* Front-end widget: Proxy + Floating renders site-wide with no shortcode, and
  Inline placement does not auto-inject.

= 0.3.0 =
Feature — transcript storage (opt-in, off by default):
* **Store transcripts** now works. Turning it on persists the visitor's message
  and the agent's reply for each exchange; leaving it off writes no message
  content at all, which is the default and is asserted by a test that sends a
  real message through the proxy and checks nothing was written.
* Retention is enforced, not just configured. A daily WP-Cron job deletes
  anything past the window. It self-schedules on a normal page load rather than
  only on activation, because a git-based update never fires the activation
  hook — otherwise a site upgrading into this feature would store content
  forever with nothing to remove it.
* Service Status gains a Transcripts card: how many messages and conversations
  are held, the oldest record, the retention window, when the next purge runs,
  a viewer for the most recent messages, and buttons to purge expired or delete
  everything. The health roll-up reports "not ok" if storage is on while no
  purge is scheduled, rather than letting an unbounded store go unnoticed.
* Stored content is stripped of markup on the way in — a transcript is a record
  of what was said, never markup to be replayed into a page.
* Uninstall drops the transcript table and clears the cron event.
* Schema version 3; the table is created automatically on upgrade.

= 0.2.4 =
Fixes:
* Installs no longer receive the project's internal files. Git-as-deploy installs
  the GitHub branch archive, so deploy.bat's exclusions -- which only ever applied
  to the local mirror -- did not apply to real sites: every install received
  CLAUDE.md, docs/ (architecture decisions, the provisional gateway contract, the
  publishing guide PDF), composer.json, .phpcs.xml.dist and deploy.bat. Because
  .md, .pdf and .bat are served as static files from wp-content/plugins/, all of
  them were readable at a public URL on the customer's own domain. A .gitattributes
  with export-ignore now keeps them in the repository but out of the archive.

= 0.2.3 =
Fixes:
* The Logging checkbox now works. It was read from nothing at all — only the
  NPA_LOG_ENABLED constant could switch logging on, so ticking the box in the
  admin changed no behaviour. Its label also described the usage table, which
  records regardless; it now describes the diagnostic log it actually controls.
* Average latency no longer reports a meaningless "0 ms". Calls served by the
  built-in mock answer in about a millisecond, and averaging them in dragged the
  figure toward zero. Mock calls are now flagged in the usage table, excluded
  from the latency average, and counted separately; a site with no live traffic
  says so instead of showing a confident zero. (Schema version 2 — the column is
  added automatically on upgrade.)
* Store transcripts is disabled rather than left looking functional. The setting
  was sanitised and stored but nothing ever read it: no transcript table, no
  write path, no retention purge. Message content has never been persisted, and
  the admin and readme now say so plainly instead of implying an opt-in exists.
* Suggested prompts helper text now states that extra lines beyond six are
  ignored, which is what the sanitiser has always done.

Tests:
* Settings: the logging setting switches the diagnostic log on and off.
* Usage store: mock calls are counted but excluded from average latency.

= 0.2.2 =
Fixes:
* Per-page agents now actually answer. In Proxy mode the widget rendered with its
  targeted agent but every message was relayed to the site-wide default, so
  Additional Agents and the shortcode/block `agent` override had no effect. The
  mount now carries a server signature for its agent id and the proxy honours it;
  an unsigned or forged id still falls back to the default, so the browser can
  never address an agent this site did not render.
* Service Status no longer reports "Configured: No" on a correctly configured
  Embed-mode site. The check read Proxy-only fields regardless of mode; both it
  and the Home checklist now share one mode-aware test.
* Usage history and the busiest-agents chart now attribute calls to the agent that
  actually answered rather than always the default.
* deploy.bat no longer strips the update checker's vendor/ directory when
  mirroring to a Local site (a bare robocopy /XD name matches at any depth).

Tests:
* Environment: the plugin header and NPA_VERSION must agree (ADR-002), the update
  checker library must be loaded, and the checker must be registered — the three
  ways a release can silently fail to ship.
* Message proxy: a signed agent id routes to that agent; a forged one does not.
* Front-end widget: the mount carries a valid signature for its agent id.

= 0.2.1 =
Admin experience and widget customization overhaul:
* Reworked admin UX with a dedicated Appearance tab and a settings dashboard.
* Multi-agent support in the admin UI.
* Page-targeting control and branded admin styling.
* Embed transport defaults to the production platform; Platform URL marked advanced.

= 0.1.0 =
Initial build (feature-complete against the mock gateway):
* Plugin scaffold, coding standards, and git-as-deploy tooling.
* Gateway client contract with mock and HTTP implementations.
* Settings storage with whitelisting sanitization and wp-config-first secret handling.
* Durable usage table (dual-write), courtesy budget meter, and Service Status.
* Admin page: General / Agent / Service Status / Tests.
* REST proxy with nonce-protected permission callback and friendly error mapping.
* Accessible front-end widget, `[newtide_agent]` shortcode, and Gutenberg block.
* Widget customization (admin-wide): four launcher positions, light/dark/auto colour scheme, header title, pill or bubble launcher, and an optional "Powered by" line; auto-open delay, hide-on-mobile, remember open state, audience gate (everyone / logged-in / logged-out), and per-page suppression by ID; custom input placeholder, clickable suggested prompts, and a custom error message. Settings split across new Appearance and Behavior tabs.
* Publishing tab: an in-plugin walkthrough of how to make a RisingTide agent public (enable public access, create a key, get the embed snippet) so the setup workflow lives next to the plugin settings.
* Embed mode (Connection mode = Embed): injects RisingTide's official agent-embed.js widget using a publishable pk_ key, honouring the enable / audience / per-page-exclusion gates. Floating (site-wide bubble) or inline (via the shortcode/block) placement. The existing Proxy mode (the plugin's own widget through a server-side gateway) remains the default.

== Upgrade Notice ==

= 0.19.6 =
Agents using Site knowledge now find pages that word things differently, and can read pages other plugins generate.

= 0.19.5 =
Agents using Site knowledge now see the part of a page that matched their search, not only its opening.

= 0.19.4 =
The matching pages beside a search answer are ranked by how well they fit the question, and questions with a single telling word now find pages.

= 0.19.3 =
Crawlers that follow example search questions no longer use agent turns, and visitors who leave early are no longer reported as host failures.

= 0.19.2 =
Privacy fix: visitors who continue a kept search answer in chat no longer share a conversation. The log of search terms is now off unless you turn it on.

= 0.19.1 =
The matching pages beside a search answer now appear for question-form searches, not only for keywords.

= 0.19.0 =
The site's search results page is now answered by the agent, with the classic matching pages beside the answer. Switch it off under NewTide Agent → Search → Site search to keep the theme's page.

= 0.3.1 =
Fixes a bug where the widget never appeared in Proxy mode even with the widget enabled and set to show on all pages.

= 0.3.0 =
Adds opt-in transcript storage with an enforced retention window. Off by default; no message content is stored unless you turn it on.

= 0.2.2 =
Fixes per-page agents being ignored in Proxy mode: every message was answered by the site-wide default agent.
