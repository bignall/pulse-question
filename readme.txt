=== Pulse Question ===
Contributors: bignall
Tags: question of the day, daily question, prompts, engagement, journal
Requires at least: 6.4
Tested up to: 7.1
Requires PHP: 8.1
Stable tag: 0.20.2
License: GPLv2 or later

A question of the day for WordPress: a queue you control, member answers checked by Claude, a daily email and share images.

== Description ==

Pulse Question asks your visitors one thought-provoking question each day. Members answer, vote and reply. Claude can write the questions and check every answer before it appears. Each new question goes out by email and to social media. Guides: https://bignall.github.io/pulse-question/


* Questions → Queue: add questions one per line, approve the ones waiting for approval, drag to set the order and see the day each will be asked. "Ask now" makes a question today's.
* Questions move from draft to waiting for approval to approved (in the queue) to asked. Your own questions can be approved straight away. A question only appears on the site once it has been asked.
* Each day at the time you choose, the next approved question becomes the question of the day. When the queue is empty, the question asked longest ago is asked again, so there's always a question.
* Show it with the "Question of the day" and "Past questions" blocks or the [pulse_question] and [pulse_question_past] shortcodes. Each question has its own page; asked questions are listed at /questions/, and by category.
* Settings can make a page with both blocks and set it as the home page.
* Your logo and colours on share images, in the email and on the site. It inherits your theme's fonts and follows Automatic.css; restyle with the --pq-accent, --pq-card-bg, --pq-border and --pq-radius CSS properties, or turn the plugin's styles off and use Etch or another builder (pulse_question_view query argument).
* A setup checklist walks new sites through everything.
* Questions written by Claude (optional, with your own Anthropic API key): on demand or to keep the queue topped up, waiting for your approval unless you choose otherwise.
* Answers from members, or from anyone who types their email address (an account is made for them; a member's address must confirm by email first), with votes, replies and reports. Members can log in with an emailed link. Members can join with their Google account. Today's question has its own answer box, with the top answers so far and recent answers under it. New members are offered your mailing list (FluentCRM). The boxes start unticked; a setting can tick them.
* Automatic moderation: Claude checks each answer against your guidelines and publishes it, holds it for you, or keeps it off the site.
* Daily email: each new question, with yesterday's top answers, sent as a FluentCRM campaign (on this site or another) or by a simple built-in sender with unsubscribe links.
* Social sharing: a share image for each question, share tags for links, share buttons, and automatic posts through a webhook (Zapier, Make, n8n and others).
* Works with To-do Hub: a task when the queue gets short, when questions or answers are waiting for approval, or when the daily email or a social post fails.
* Built on WP Foundation (activation, upgrades, uninstall, multisite, deactivation survey).

== Installation ==

1. Upload the plugin and activate it, or install it from the Plugins screen.
2. Open Questions → Settings and follow the setup checklist at the top.
3. To let visitors answer, turn on "Anyone can register" (role: Subscriber) under Settings → General. On a multisite network, choose "User accounts may be registered" under Network Admin → Settings instead.
4. Optional: add an Anthropic API key for questions written by Claude and automatic moderation, and connect FluentCRM for the mailing list.

== Frequently Asked Questions ==

= Do I need a Claude (Anthropic) API key? =

No. Without one, you write the questions and every answer waits for you to approve it. With one, Claude can write questions for your approval and check each answer as it's posted. You pay Anthropic for what you use: checking an answer costs roughly half a cent with the default model.

= Can people answer without an account? =

No. Answering, voting and reporting need a free account, which keeps spam down and lets members get the daily email. Guests can read everything.

= Do I need FluentCRM? =

No. Without it, members' choices are kept on your site and the built-in sender emails the daily question (fine for a few hundred members). With FluentCRM, on the same site or another, the email is sent as a FluentCRM campaign through your email service.

= What happens when I run out of questions? =

The question asked longest ago is asked again, so there's always a question. You also get a To-do Hub task, if you use it, and Claude can top up the queue automatically.

= Does it post to Facebook, Instagram or X directly? =

It sends each new question, with a ready-written post and its share image, to a webhook address from Zapier, Make, n8n, Pabbly or IFTTT. Your automation posts it to whichever networks you connect there.

= Will it work with my theme or page builder? =

It works with block and classic themes, with blocks, shortcodes and its own templates. For Etch and other builders, query questions with the pulse_question_view argument (today or past) and turn the plugin's styles off if you style everything yourself.

== Screenshots ==

1. Today's question, with the Answer button, share links and past questions.
2. Answers: members answer, like, reply and report. A held answer is shown only to its author.
3. The Queue: today's question, adding questions, Claude, and questions waiting for approval.
4. The daily email, with yesterday's top answers.
5. A share image, made for every question.
6. The setup checklist.

== Upgrade Notice ==

= 0.6.0 =
Adds branding settings and a setup checklist, and renames the plugin's data to longer, unique names. The data moves by itself; back up first, as with any update. Check any page-builder template you made for questions afterwards.

== External services ==

When you use "Write with Claude" or automatic top-up, the plugin sends the guidance from Settings, the names of your question categories and the titles of your latest 300 questions to the Anthropic API (api.anthropic.com), to write new questions. Nothing is sent until you add an API key. When automatic moderation is on (the default once a key is added), the text of each answer and the question it answers are sent to the Anthropic API, together with your moderation guidelines, to decide whether to publish it. Member names and email addresses are not sent. Anthropic's terms: https://www.anthropic.com/legal/commercial-terms and privacy policy: https://www.anthropic.com/legal/privacy

If you turn on Sign in with Google (Settings → Members), a visitor who clicks "Continue with Google" is sent to Google (accounts.google.com) to sign in. Your site then sends Google your client ID and secret and a one-time code (oauth2.googleapis.com) and gets back that person's Google account id, verified email address and name (openidconnect.googleapis.com), to log them in or create their account. Nothing is sent until you add a Google client ID and a visitor clicks the button. Google's terms: https://policies.google.com/terms and privacy policy: https://policies.google.com/privacy

If you connect a FluentCRM site on another domain (Settings → Mailing list), each new member's email address, name, chosen lists and tags are sent to that site's REST API. With FluentCRM on the same site, nothing leaves your site.

If you set a social webhook address (Settings → Social sharing), each new question's text, link, background, category and share image address are sent to that address, which you choose (for example Zapier, Make or n8n). Nothing is sent until you add one.

The daily email, when turned on, goes through FluentCRM (on this site, or the FluentCRM site set under Members, as a campaign to your lists) or through WordPress's own email (wp_mail) to members who chose it.

Share links on question pages are plain links to Facebook, X, LinkedIn, Pinterest and Bluesky's share pages; nothing is loaded from those sites until a visitor clicks one.

Share images use the Inter font by The Inter Project Authors, under the SIL Open Font License 1.1 (assets/fonts/LICENSE-Inter.txt).

== Changelog ==

= 0.20.2 =
* The uninstall option has a tab of its own in Settings. If you choose to delete your data with the plugin, the tab shows a red mark, and saving asks you to confirm first.
* On a multisite network, the option is only on the main site, because that is the one that counts, for every site in the network.

= 0.20.1 =
* Each tab in the Queue has a title at the top. Approve all is beside the Waiting for approval title.

= 0.20.0 =
* The Queue is in tabs: Today, Up next, Waiting for approval, Add questions and Write with Claude. The tabs show how many questions are queued and waiting, with a red mark when the queue is getting low.
* After you approve, add or reorder questions, the page comes back to the tab with the result.
* When you change the order, Save order stays in view, and leaving without saving asks first.
* The setup checklist, the About page and new To-do Hub tasks open the right tab.

= 0.19.0 =
* Works on multisite networks. One account works on every site, and each site keeps its own mailing list choices: joining or unsubscribing on one site changes nothing on the others, and the built-in daily email goes only to the people who chose that site.
* On a network, the sign-up page and sign-up forms work on each site instead of sending people to the network's sign-up page. Someone who already has an account on another site gets a link by email to confirm they want to join this one too.
* On a network, anyone who can edit posts on any of its sites keeps logging in with their password, not with an emailed link.
* Nothing changes on single sites.

= 0.18.0 =
* The setup checklist has a page of its own, first in the Questions menu, with a progress bar. Steps are in groups, and ones that aren't for you can be skipped. It leaves the menu when everything is done, or when you hide it, and you can open it again from Help or About. Steps you've already ticked stay ticked, and if you hid the old checklist this one stays hidden too.

= 0.17.0 =
* New: Questions → Help answers common questions, with links to the settings each answer is about, and gives you your version details to copy when you ask for help.
* A thank-you line with this plugin's version is at the bottom of every Pulse Question screen, not only About.

= 0.16.0 =
* New: an About page, last in the Questions menu. It has the guides, support and free registration, features that are easy to miss, and the free plugins that work with Pulse Question, each with its status and a button to download or activate it.

= 0.15.0 =
* New: the Queue has a Status column, with small pills for what each question has: a featured image (Image), text (Long), its own short version (Short) and an ad made by Ad Network Bridge (Ad). All Questions shows the same pills in its Status column.

= 0.14.2 =
* Fixed: saving a question turned apostrophes, quotes and & in its short version into codes such as &#039;, with more added each time. Updating also repairs short versions this has already happened to.

= 0.14.0 =
* People whose address is already confirmed in FluentCRM (from another list or site) no longer have to be told to look for a confirmation email that isn't coming. Add a hidden field named pulse_question_confirmed_to to your own sign-up form, with the address of a page on your site, and they go to that page after signing up. Everyone else still goes to the form's redirect_to. Forms without the field work as before.

= 0.13.1 =
* Fewer "Excluded by 'noindex' tag" reports in Google Search Console. The log-in, sign-up, vote and "Continue with Google" links on question pages now all point to one log-in address with rel="nofollow", instead of a separate wp-login.php?redirect_to=… address for every question. Visitors still come back to the question after logging in or joining, with or without JavaScript. Links on the log-in page are marked nofollow too.

= 0.13.0 =
* Claude can write tips instead of questions, for sites that post a daily tip. Choose Tips under Settings → Claude → What to write. Each tip comes with a short statement title (no question mark), a one- or two-sentence short version saved as the excerpt, and a full tip of two or three short paragraphs ending in a "Try this:" line, plus a category. Repeats are still left out by title. Questions stay the default, so existing sites write questions exactly as before.
* The Claude button and messages in the Queue and Settings say "entries" instead of "questions", so they fit questions, tips or anything else: "Write with Claude", "Write entries", "Writing entries failed", "Approve Claude's entries straight away" and so on.

= 0.12.5 =
* Much smaller download: the plugin calls the Anthropic API through WordPress's own HTTP functions instead of bundling Anthropic's PHP library. The zip is about 0.7 MB instead of 6.4 MB. Writing questions and moderating answers work as before, with the same models, prompts, retries and error messages.
* The answer check's time limit (pulse_question_moderation_timeout, 25 seconds by default) now applies to each request. pulse_question_claude_timeout (180 seconds) applies to writing questions.

= 0.12.4 =
* Share icons are smaller and sit in a light rounded box, with "Share this question" in small text above them. Change the box with --pq-share-border and --pq-share-radius.
* Less space above and below the line before the answers.
* [pulse_question_image fallback="logo"] shows your logo on a soft panel when a question has no featured image, on wide screens where the image would sit beside the text.
* Top and recent answer cards are tighter and sit in up to three columns where there's room, with the byline at the bottom of each card. Hovering a card changes only its background, so the text stays readable.
* The answer form has a smaller Post answer button, a brighter border on the answer box (set --pq-input-border to change it) and reads "Your answer:".
* The Good question pill and the answers' heart buttons have hover text ("Like this question? Give it a vote", "You liked this answer", and so on).

= 0.12.3 =
* The sharing feed includes each category's page address, so other sites can link to it.

= 0.12.2 =
* Category names with "&" (like "Work & Money") show correctly in page builders such as Etch, which showed "Work &amp;amp; Money", and in the social webhook's category.

= 0.12.1 =
* New shortcodes for page builders such as Etch: [pulse_question_image] shows a question's featured image (and nothing without one), and [pulse_question_short] shows its short text with a "Read more" link when there's more. Inside a loop they show the loop's question.

= 0.12.0 =
* Share questions with other sites you run. Make a key for each site in Settings → Sharing. The other site (with the Pulse Question companion plugin) fetches the latest asked questions about once a day: their text, short version, featured image, categories and number of answers. Questions waiting in the queue and the answers themselves are never shared. Revoke a key to stop sharing with that site.

= 0.11.0 =
* Questions (and tips) can have a featured image. It's shown on the question's page, on cards, on the home page and in the daily email, and used when the question is shared on Facebook, X and in link previews. Instagram keeps the generated image.
* A question's text can now be a whole tip. Where space is short (cards, the home page, the daily email, share descriptions, social posts), the "Short version" is shown with a "Read more" link; without one, the text itself is shown if it's short, or its first sentences.
* Cards show each question's short text under it.

= 0.10.1 =
* With EtchwpKits SEO on, question pages share the question's own image again. EtchwpKits writes the share tags and Pulse Question gives it the image, the same way it works with Yoast SEO and Rank Math. Before, a shared question showed the site's share image.

= 0.10.0 =
* Visitors can answer and reply with just their email address, without signing up first. A new address gets an account and a welcome email with a confirm-and-log-in link and a set-a-password link. An address that already has an account confirms by email before its answer goes to moderation. The mailing-list boxes show in the form too. Turn it off with Answer with email in Settings → Members (it also needs Anyone can register).
* Members can log in with an emailed link from the login page (Log-in links in Settings → Members). Links work once and expire; staff accounts are never logged in by a link.
* When logged in, the answer form has no email or name fields.

= 0.9.12 =
* Contacts sent to FluentCRM now include a signup_site value (the site title, or set it with the pulse_question_signup_site filter). If your FluentCRM has a "Signup site" contact field (slug signup_site), its emails can say which site someone joined from with {{contact.custom.signup_site}}. Without that field, FluentCRM ignores it.

= 0.9.11 =
* With Ad Network 0.7.0 or later, any post loop can show a random pick of past questions: choose "Past questions (Pulse Question)" under Random pick in a Query Loop block (with the post type set to Questions), or use adn_random = pulse-question/past-questions in an Etch loop. Today's question is left out. The pulse_question_view = random argument keeps working.

= 0.9.10 =
* New query argument value for Etch and other page builders: pulse_question_view = random. With Ad Network 0.5.1 or later it gives a random pick of past questions, newer ones more likely, using the Content sources settings; without Ad Network it works like "past". Category filters work with it.

= 0.9.9 =
* With Ad Network 0.5.0 or later active, "Recent answers" and the past question cards show a random pick on each page view instead of always the newest, with newer ones more likely. Set how many to pick from and how strongly to favour new ones under Ads → Settings → Content sources. Cached pages vary too.
* While Ad Network shows the past question cards, they have no page links. Without Ad Network, both lists work as before.

= 0.9.8 =
* A support box on the Settings and Queue screens, with optional free registration shared with RB Creative Solutions' other plugins. Nothing is sent unless you fill in the form.
* New sites start with the mailing list boxes unticked, since a ticked box doesn't count as consent in the EU and UK. Sites that saved their settings keep their choice.
* The readme lists Sign in with Google under External services.
* Tidier code for the WordPress.org review: database tables are named the way WordPress recommends, and translations are left to WordPress to load. Nothing changes in how it works.
* Built on WP Foundation 0.1.10.

= 0.9.7 =
* The Settings page now uses WP Foundation's settings page (0.1.5): the same tabs, single Save button, unsaved-change warnings and password-manager protection, now shared with other plugins.
* Google sign-in and the mailing list's other-site login have one setting per row.
* The mailing list's application password can now be removed, like the other saved secrets.

= 0.9.6 =
* Password managers such as LastPass can no longer change the Google client ID, the mailing list user name or the saved secrets on the Settings page. Only typing, pasting or dropping text changes them; anything else is put back, including just before saving.

= 0.9.5 =
* Browsers and password managers no longer fill in the Google client ID, the mailing list user name or the saved secrets (Anthropic API key, Google client secret, application password) on the Settings page. Chrome took them for a log-in form, so saving could store your own email or password there.

= 0.9.4 =
* The Settings page is now in tabs: General, Claude, Answers, Members, Mailing list, Daily email, Social and Branding. One Save button saves every tab and brings you back to the one you were on. Tabs with unsaved changes are marked, you're warned before leaving with unsaved changes, and Cmd/Ctrl+S saves.
* Members and the mailing list have their own tabs. The sign-up box labels are now under Mailing list.
* Fixed the colour pickers hiding their labels under Branding.

= 0.9.3 =
* New Home screen icon setting (Settings → Branding): a square icon for iPhones and iPads in place of WordPress's one from the site icon, whose see-through corners show as black there.

= 0.9.2 =
* New FluentCRM sender setting (name, address and reply-to) for the daily email, so it can come from your site's name instead of FluentCRM's default sender.

= 0.9.1 =
* Share links are now round icons in each network's colour, with the name as a hover label in your main colour, under "Share this question". On today's question they come before the answer box. New [pulse_question_share] shortcode for page builders.

= 0.9.0 =
* Instagram-ready automatic posts: the webhook now also sends instagram_image_url, a 1080×1350 portrait JPEG (Instagram only takes JPEG), and instagram_text, a caption that points to the link in your bio since Instagram captions can't have clickable links.

= 0.8.2 =
* Fixed curly quotes and other special characters showing as codes such as &#8217; in social posts, the daily email subject and heading, share-button text and share tags.

= 0.8.1 =
* A member whose name is an email address (often a display name nobody changed) is shown by the part before the @, so email addresses never appear with answers or in the daily email.

= 0.8.0 =
* Sign in with Google: members can join or log in with their Google account, on the log-in and sign-up pages and in the answer box. Set it up under Settings → Members.
* An answer box under today's question, so visitors can answer without leaving the home page.
* Until today's question has answers, yesterday's top answers are shown instead. The newest answers to any question are listed too (five by default).
* Past question cards have an answers button, and take the site's colours.
* New shortcodes for page builders: [pulse_question_answer_box], [pulse_question_top_answers], [pulse_question_recent_answers] and [pulse_question_answers_button].

= 0.7.0 =
* Today's question now shows its top answers so far (three by default), each linking to the full answer, with a "Read all" link. Set the number, or 0 for none, under Settings → Answers; the Question of the day block and [pulse_question answers="5"] can override it.

= 0.6.2 =
* Fixed the message shown when Anthropic's servers are busy, which read "PulseQuestion\Vendor\Anthropic's servers…".

= 0.6.1 =
* The plugin's author is now RB Creative Solutions.

= 0.6.0 =
* Branding: choose the logo for share images (your site's logo or icon, the Pulse Question logo, or any image) and your two colours, used on the site, in the daily email and on share images.
* A From name and address for the built-in daily email.
* A setup checklist at the top of Settings, and a notice after activation that leads to it.
* Guides at https://bignall.github.io/pulse-question/
* Tested with WordPress 7.1. Checked with the WordPress coding standards.
* Uninstalling (with "delete all data" on) also removes members' Pulse Question details.
* Sites upgrading keep the Pulse Question logo on share images until they choose another.
* Longer, unique names (wordpress.org asks for prefixes of at least four letters): pq_ becomes pulse_question_, the post type is now pulse_question, the taxonomy pulse_question_category, and the query argument pulse_question_view. Upgrading moves each site's data once, by itself. Queries using the old names (such as Etch loops) keep working, and so do unsubscribe links in emails already sent.

= 0.5.0 =
* Daily email: each new question goes out about a minute after it's asked, once a day, with yesterday's three most-liked answers. With FluentCRM, it's sent as a campaign to your daily email lists; without it, a built-in sender emails members who chose the daily email, 40 a minute, with unsubscribe links. Settings for the subject, an opening line, the button text and the number of answers, plus Preview, Send me a test and Send now. Failures are retried hourly and get a To-do Hub task.
* Social sharing: a 1200×630 share image for each question (or its featured image), share tags for links (handing the image to Yoast SEO or Rank Math when they're active), share links under each question, and automatic posts through a signed webhook, with a test button. Failures are retried and get a To-do Hub task.
* Fix: with FluentCRM on another site, double opt-in contacts now get FluentCRM's confirmation email. Before, they stayed pending without one.
* The mailing list settings and Test connection now name the FluentCRM permissions the user needs.

= 0.4.1 =
* A "Test connection" button for the mailing list (Settings → Members). It checks the saved settings step by step and says which step failed and what to do: a redirect that drops the login, wrong or refused details, a server that drops the login header, a user without FluentCRM permission, FluentCRM not active, or list ids that don't exist.

= 0.4.0 =
* Answers: logged-in members answer each question, vote for good questions, like answers, reply and report. Answers sort by top or newest.
* Members: the sign-up form offers the daily question email and news and offers. Both boxes are ticked by default (a setting turns this off), and members who signed up earlier see them with their first answer. Sign-ups go to FluentCRM on this site or on another site, with double opt-in, and are retried if they fail.
* Automatic moderation by Claude against guidelines you can edit: fine answers appear straight away, doubtful ones wait for you, and clearly bad ones are kept off the site. If the check fails, the answer is held and checked again. Other modes: hold everything, or WordPress's own settings.
* Reported answers are hidden after a number of reports you choose. To-do Hub task for answers waiting for review. A Check column under Comments.

= 0.3.0 =
* Questions written by Claude: a "Write questions" button in the Queue (with an optional theme), and optional automatic top-up when the queue gets short. Claude's questions wait for approval unless auto-approve is on. Editable guidance (default: big variety, politics only on rare occasions), model and effort settings, and a log of recent batches. Needs an Anthropic API key (Settings, or PULSE_QUESTION_ANTHROPIC_API_KEY in wp-config.php).

= 0.2.0 =
* Styles follow Automatic.css (colours, spacing, type sizes, corners) when the site has it, with the logo's orange and teal as fallbacks, and a pulse line under today's question. A new setting turns the plugin's styles off for sites styled entirely in a builder.
* New query argument for page builders such as Etch: pq_view = today (the question of the day) or past (asked questions, last asked first).
* A question's date is now the day it was last asked, so builders and themes can show and sort by it.

= 0.1.0 =
* First release: questions with approval, the queue, the daily pick (with reuse when the queue is empty), blocks, shortcodes, question pages and categories, and To-do Hub tasks.
