# Members and mailing list

## Joining

Visitors sign up on WordPress's own registration page, or just by answering with their email (below). Both show two extra boxes:

- **Send me the question of the day by email**
- **Also send me occasional news and offers**

Both start unticked, and neither is required. **Tick both boxes to begin with** ticks them. Members who signed up some other way see the same boxes once, with their first answer. If they untick both, they aren't asked again. You can change both labels, or leave the second one empty to hide it.

### Answering with just an email

Visitors don't have to sign up before answering. Logged out, the answer form asks for their email address (never shown), an optional name to show, and the same two mailing-list boxes. Logged-in members don't see these fields. Turn it off under **Settings → Members → Answer with email**. It needs **Anyone can register**.

- **A new address:** a member is made for it and the answer is moderated as usual. The visitor isn't logged in (anyone could type any address). We email them a link that logs them in, valid once for 7 days, and a link to set a password if they want one.
- **An address that already has an account:** the answer stays out of sight until the owner clicks the link we email them, valid once for 3 days. The link logs them in and sends the answer to moderation. Unconfirmed answers are deleted after 7 days. This way nobody can post as a member just by knowing their address.
- **Mailing list:** while **Double opt-in** is on, a new address's choices wait until they click our link. That link proves the address, so they're added to FluentCRM as subscribed and FluentCRM's own confirmation email isn't sent as well. With double opt-in off, the choices apply at once, as for members who join.
- **Limits:** spam caught by Akismet or disallowed words makes no account and sends no email. Each connection can make 3 new accounts an hour (10 a day). Each address gets at most 5 emails a day, and each connection can cause at most 10 an hour. A hidden field catches simple bots.

Opening a link shows a button, and only pressing it uses the link, so email scanners that open links don't use them up. Accounts that can edit posts are never logged in by a link.

### Log-in links

With **Settings → Members → Log-in links** on, the log-in page offers *Email me a log-in link instead*. The member types their address and gets a link that logs them in. It works once, for 20 minutes. The page says the same thing whether or not the address has an account. Editors and administrators keep using their password.

### Sign in with Google

Members can join or log in with their Google account instead of making a password. The *Continue with Google* button appears on the log-in and sign-up pages and in the answer box.

1. In [Google Cloud → Clients](https://console.cloud.google.com/auth/clients), create an OAuth client of type **Web application**. (The first time, Google asks you to set up the consent screen: your site's name, a support email and your privacy policy link. The scopes needed are `openid`, `email` and `profile`, which don't need Google's review.)
2. Under **Authorized redirect URIs**, add the address shown in **Questions → Settings → Members → Sign in with Google**. It looks like `https://example.com/wp-admin/admin-post.php?action=pulse_question_google`.
3. Paste the **Client ID** and **Client secret** into that setting, or keep them out of the database with `define( 'PULSE_QUESTION_GOOGLE_CLIENT_ID', '…' );` and `define( 'PULSE_QUESTION_GOOGLE_CLIENT_SECRET', '…' );` in `wp-config.php`.
4. In Google Cloud, **publish** the app (Audience → Publish app) so anyone can sign in, not only test users.

How members are matched:

- A Google account is linked to the member with the same verified email address, or a new member is made (only when **Anyone can register** is on).
- Accounts that can edit posts (editors and administrators) aren't linked: they keep signing in with their password.
- New members see the mailing-list boxes with their first answer, as above.

**In the EU and UK, a pre-ticked box doesn't count as consent.** That's why the boxes start unticked. If you have visitors there, leave **Tick both boxes to begin with** off. Double opt-in (below) helps either way.

## On a multisite network

One account works on every site of the network, so members log in once. People become members of a site when they sign up, answer or vote there.

**Mailing list choices belong to one site.** Someone who asks for the daily email on one site gets only that site's email. They see the boxes again with their first answer on another site. Unsubscribing on one site doesn't touch the others.

Turn on sign-ups in **Network Admin → Settings → Registration Settings** by choosing **User accounts may be registered**. It covers every site. WordPress's own sign-up page (`wp-signup.php`, on the main site) opens too; it makes accounts but doesn't show the mailing list boxes.

- Each site has its own sign-up page, and forms that post to `wp-login.php?action=register` work as on a single site.
- **An address that already has an account:** we email a link to confirm, valid once for 3 days. It makes them a member of this site and applies the boxes they ticked. With double opt-in on, it counts as the confirmation, so they're added to FluentCRM as subscribed. They then go to `pulse_question_confirmed_to` if your form has it.
- Anyone who can edit posts on any site of the network keeps logging in with their password.
- Settings, including the FluentCRM lists and tags, are separate for each site.
- If you turn a single site into a network, its members' choices are kept for that site.

## Where members go

Under **Settings → Mailing list → Connection**, choose one:

- **Not connected yet:** each member's choice is kept on the site, and the [built-in sender](daily-email.md) emails those who chose the daily email.
- **FluentCRM on this site:** contacts are added straight to FluentCRM.
- **FluentCRM on another site:** contacts are sent to that site's FluentCRM through its REST API. Use this when your mailing list lives on a different WordPress site.

Then set:

- **List ids:** the FluentCRM list(s) for the daily email.
- **Marketing list ids:** added when a member ticks the news-and-offers box.
- **Tag ids:** added to every contact, for example to record where they signed up.

The numbers are on **FluentCRM → Lists** and **Tags**.

With **double opt-in** on (the default), new contacts are *pending* until they click the link in FluentCRM's confirmation email. Only confirmed contacts get mail.

FluentCRM doesn't send that email to someone who is already subscribed, for example through another site that shares the same FluentCRM. If you have your own sign-up form that posts to `wp-login.php?action=register`, tell it where to send them instead of a "check your inbox" page:

```html
<input type="hidden" name="redirect_to" value="https://example.com/?joined=1">
<input type="hidden" name="pulse_question_confirmed_to" value="https://example.com/email-confirmed/">
```

New contacts go to `redirect_to`; already confirmed ones go to `pulse_question_confirmed_to`, which must be a page on the same site.

If a sign-up can't be sent (say the other site is down), it's tried again every hour. **Latest subscriptions** in Settings shows recent results.

## FluentCRM on another site

On the FluentCRM site:

1. Choose the user Pulse Question will act as. An administrator works. Otherwise, under **FluentCRM → Settings → Managers**, give the user:
   - **Add, update and import contacts**
   - **Create and update tags, lists, companies and segments**: needed to add contacts to lists and tags.
   - **Write and send emails**: needed for the [daily email](daily-email.md).
2. Under **Users → Profile** for that user, create an **application password**. It's a special password for apps, not their normal one.

Back on your Pulse Question site, enter the other site's address (exactly as it appears in the browser, with `https://`), the user name and the application password, and save.

## Test connection

**Test connection** checks the saved settings one step at a time. It says which step failed and what to do, and adds nobody to the list.

![Test connection explaining that the login isn't reaching WordPress](images/test-connection.png)

| It says | What to do |
|---|---|
| The address redirects to … | Use the address it suggests. Redirects (http → https, or adding www) drop the login. |
| The site refused the user name or application password | Make a new application password for that user and paste it in. A normal login password won't work. |
| The details are right, but the REST API doesn't see them | The server is dropping the login header, or a security plugin blocks REST API logins. On Apache, add `SetEnvIf Authorization "(.*)" HTTP_AUTHORIZATION=$1` to `.htaccess`, above the WordPress rules. |
| Application passwords look switched off | The site isn't on https://, or a security plugin turned them off. |
| Logged in, but not allowed to use FluentCRM | Give the user the permissions above. |
| FluentCRM isn't active on that site | Activate it, or check the address. |
| List id … isn't in FluentCRM | Use one of the ids it lists. |
