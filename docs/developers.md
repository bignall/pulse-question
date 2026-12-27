# Developers

## Actions

| Action | Arguments | When |
|---|---|---|
| `pulse_question_new_day` | `$id, $day, $reused` | A new question of the day is chosen |
| `pulse_question_claude_wrote` | `$ids, $trigger` | Claude's questions were added (`manual` or `auto`) |
| `pulse_question_member_joined` | `$user_id, $marketing, $list` | A member made their mailing-list choice |
| `pulse_question_answer_hidden` | `$comment_id` | Reports hid an answer |
| `pulse_question_email_sent` | `$ok, $detail` | After each try at sending the daily email |
| `pulse_question_unsubscribed` | `$user_id` | A member unsubscribed from the built-in email |
| `pulse_question_social_posted` | `$ok, $message` | After each automatic social post |

## Filters

| Filter | Value |
|---|---|
| `pulse_question_claude_base_url` | API address, for a proxy or gateway |
| `pulse_question_claude_timeout` | Seconds for writing questions (default 180) |
| `pulse_question_moderation_timeout` | Seconds for an answer check while the member waits (default 25) |
| `pulse_question_email` | The daily email: `subject`, `preheader`, `body`, `url` |
| `pulse_question_email_colors` | `accent`, `text`, `muted` |
| `pulse_question_email_batch_size` | Built-in sender, emails per minute (default 40) |
| `pulse_question_share_image` | The share image for a question: `url`, `width`, `height`, `path` (or null) |
| `pulse_question_share_image_colors` | `background`, `text`, `label`, `accent`, `line` |
| `pulse_question_share_image_logo` | Path to the logo file |
| `pulse_question_share_image_font` | Path to a TTF or OTF font |
| `pulse_question_pills` | What a question has, in the Queue and on All Questions: `key => [ label, title ]`; also gets the question's ID |
| `pulse_question_share_links` | Share links: `key => [ label, url ]` |
| `pulse_question_social_payload` | The data sent to the social webhook |
| `pulse_question_signup_site` | The site name sent to FluentCRM as the `signup_site` custom value (default: the site title) |
| `pulse_question_seo_plugin` | Name of an SEO plugin writing share tags (the plugin then skips its own) |
| `pulse_question_setup_steps` | The setup checklist |
| `pulse_question_block_templates` | `false` turns off the block-theme templates |
| `pulse_question_feed_count` | Questions in the sharing feed (default 30, at most 100) |
| `pulse_question_feed_item` | One question in the sharing feed |

## REST routes

`GET /wp-json/pulse-question/v1/feed` needs a sharing key instead: see [Sharing with other sites](sharing-with-other-sites.md).

These two need a logged-in member and an `X-WP-Nonce` header (`wp_rest`):

- `POST /wp-json/pulse-question/v1/vote` with `type` (`question` or `answer`) and `id`: toggles a vote and returns the count.
- `POST /wp-json/pulse-question/v1/report` with `id`: reports an answer.

## Data

- **Questions:** post type `pulse_question`, categories `pulse_question_category`. The statuses are `draft`, `pending`, `pulseq_approved` (queued) and `publish` (asked); post statuses can be at most 20 characters. `_pulse_question_asked` holds each day asked, and `_pulse_question_last_asked` holds the last.
- **Answers:** comments on questions, with `_pulse_question_votes` (likes), `_pulse_question_check` (the moderation verdict) and `_pulse_question_reports`.
- **Votes:** the table `{prefix}pulse_question_votes`.
- **Members' choices:** user meta such as `_pulse_question_joined` (chose the daily email) and `_pulse_question_marketing`. On a multisite network these end in the site's id, such as `_pulse_question_joined_3`; `PulseQuestion\Members\SiteMeta::key()` gives the right one.
- **Settings:** the option `pulse_question_settings`.
- **Sharing keys:** the option `pulse_question_share_keys` (each key's label, dates and a hash, never the key itself).

### Names before 0.6.0

Before 0.6.0, everything used the prefix `pq_`: the post type `pq_question`, the taxonomy `pq_category`, the query argument `pq_view`, and so on. Upgrading moves a site's data to the new names once, by itself. Queries that still use the old post type, taxonomy or `pq_view` keep working, but switch them to the new names when you can. The CSS classes (`pq-…`) haven't changed.

## Building from source

```bash
composer install      # installs WP Foundation and the Anthropic SDK, prefixed with Strauss
composer test         # unit tests
vendor/bin/phpcs      # WordPress coding standards and PHP 8.1 compatibility
bin/build-zip.sh      # writes dist/pulse-question-<version>.zip
npm install && npm run site:build   # this site, into _site/
```

Pushing a tag such as `v0.6.0` that matches the `Version:` header builds the zip and publishes a GitHub release.
