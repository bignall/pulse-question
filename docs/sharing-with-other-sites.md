# Sharing with other sites

Another site you run can show this site's latest questions (or tips). It asks for them about once a day and keeps its own copy, so its pages never wait on this site. The other site doesn't need Pulse Question. It uses the Pulse Question companion plugin.

## Set it up

1. On this site, go to **Questions → Settings → Sharing**.
2. Under **Make a key for**, type the other site's name (for example `tipworld.org`) and choose **Make key**.
3. Copy the key straight away. It's shown only once, and this site keeps only a fingerprint of it.
4. On the other site, add this site's address and the key in the companion plugin.

Make one key for each site you share with. **Last used** shows when each key last fetched the questions. **Revoke** stops that site getting new questions without affecting the others.

## What's shared

The latest 30 asked questions, newest first, today's included. Each question goes with:

- its title and address
- its short version and its full text
- its featured image, in two sizes
- its categories, with a link to each category's page
- the day it was last asked
- its number of answers

Questions waiting in the queue are never shared, and nor are answers or who wrote them.

## For developers

The feed is `GET /wp-json/pulse-question/v1/feed`, or `/?rest_route=/pulse-question/v1/feed` without pretty permalinks. Send the key in an `X-PULSE-QUESTION-Key` header or as `Authorization: Bearer <key>`. Without a valid key the feed answers 401. Responses are sent with `Cache-Control: no-store`.

```json
{
  "format": "pulse-question/questions", "version": 1,
  "site": { "name": "Pulse Question", "url": "https://example.com/", "label": "Question of the day" },
  "generated": "2026-12-09T10:00:00+00:00",
  "items": [ {
    "uid": "example.com:42", "id": 42, "title": "…", "url": "https://example.com/question/…/",
    "short": "Plain text for cards", "more": true, "content": "<p>The full text</p>",
    "image": { "url": "…", "width": 1024, "height": 683, "alt": "…",
               "thumb": { "url": "…", "width": 768, "height": 512 } },
    "categories": [ { "slug": "food", "name": "Food", "url": "https://example.com/questions/category/food/" } ],
    "asked": "2026-12-09", "answers": 12, "modified": "2026-12-01T09:00:00+00:00"
  } ]
}
```

`image` is `null` for a question without a featured image. `more` says whether the full text has more than the short version.

These filters change what's shared:

- `pulse_question_feed_count` sets how many questions are shared (default 30, at most 100).
- `pulse_question_feed_item` changes or adds to one question's entry.

The keys are built on [WP Site Sync](https://github.com/bignall/wp-site-sync).
