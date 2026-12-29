# Questions

![The Queue: questions in the order they'll be asked, with tabs for today's question, approving, adding and Claude](images/queue.png)

## The queue

**Questions → Queue** is where you'll spend most of your time. It has five tabs:

- **Today** shows today's question. **Ask the next one now** replaces it straight away.
- **Up next** lists the questions in the order they'll be asked, each with its day. **Drag** to reorder, then **Save order**. *Ask now* makes a question today's. The number on the tab is how many are left, with a red mark when that's getting low.
- **Waiting for approval** lists questions that need a yes or no (Claude's, by default). You can *Approve*, *Edit* or *Reject* each one, or *Approve all*.
- **Add questions** takes one per line. Your own questions go straight into the queue unless you turn off **Settings → General → Approval**.
- **Write with Claude** has Claude write some for you.

**Status** shows what each question has: **Image** (a featured image), **Long** (text), **Short** (its own short version) and **Ad** (an ad made by Ad Network Bridge, which usually happens on the day it's asked). What it doesn't have isn't shown. **All Questions** shows the same.

**Add Question with details**, at the top, opens the full editor, for longer text, a short version, a category or a featured image.

## How a question moves along

Draft → waiting for approval → approved (in the queue) → asked.

A question only appears on the site once it has been asked. Every approved question is asked once, in queue order. When the queue is empty, the question asked longest ago is asked again, and never the same one two days in a row. So the site always has a question, and you get a To-do Hub task to add more.

## Text, short version and image

- **Text:** the editor's content. A line or two of background, or a whole tip. It's shown in full on the question's own page.
- **Short version** (optional): shown where space is short: on cards, on the home page, in the daily email, as the share description and in social posts, with a **Read more** link to the full text. Without one, the text itself is used when it's about 40 words or fewer, or else its first sentences.
- **Featured image** (optional): shown on the question's page, on cards, on the home page and in the daily email, and used as the share image on Facebook, X and in link previews. Without one, shares use the generated image. Instagram always uses the generated image.

Existing questions with a line or two of background look the same as before.

## Tips instead of questions

Pulse Question can run a daily tip site too. Under **Settings → Claude → What to write**, choose **Tips**. Claude then writes, for each one:

- a **title** that says the tip, with no question mark;
- a **short version** of a sentence or two, for cards, emails and shares;
- the **full tip**, two or three short paragraphs ending in a "Try this:" line, shown on the tip's own page.

Say what the tips should be about under **Guidance**. You can write tips yourself with **Add Question with details**, using the title, text and short version. They're queued, approved and published just like questions.

## Categories

**Categories** (**Questions → Categories**) group past questions. Visitors can browse them, and the past-questions block can show a single category.

## Questions written by Claude

Add an [Anthropic API key](https://platform.claude.com/settings/keys) under **Settings → Claude**. To keep the key out of the database, put it in `wp-config.php` instead:

```php
define( 'PULSE_QUESTION_ANTHROPIC_API_KEY', 'sk-ant-...' );
```

- **On demand:** in the Queue, use **Write with Claude**. Choose how many, and give a theme if you like (for example "winter", or "food and family").
- **Automatic top-up:** when the queued and waiting questions cover fewer days than you set (14 by default), the hourly check writes a batch (10 by default). It runs at most once every 6 hours, and waits longer after a failure.
- **Approval:** Claude's questions wait for you, marked *Claude*, unless you turn on *Approve Claude's entries straight away*.
- **Guidance:** an editable brief. The default asks for a big variety of everyday, reflective and playful questions, with politics only on rare occasions.
- **What's sent:** the guidance, your category names and the titles of your latest 300 questions, so Claude doesn't repeat itself. Repeats are left out anyway.
- **Model:** Claude Opus 5.5 at medium effort by default. You can change both. Recent batches and their token counts are listed in Settings.
