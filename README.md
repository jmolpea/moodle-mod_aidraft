# AI Draft Builder (mod_aidraft)

A Moodle activity in which a participant fills in a Word template with their own analysis, without AI,
and uploads it. An AI then turns that analysis into a formal document, with the structure and the voice
the teacher defined.

The AI gives the analysis form and never touches its substance. It does not invent facts, it does not
decide what goes in, and it does not question or grade what the participant wrote. The result is always a
draft, marked as such on every page.

- Moodle 4.5 to 5.3
- PHP 8.1 or later (as required by each Moodle version)
- PostgreSQL, MySQL or MariaDB
- No Composer dependencies

Maturity: alpha (0.1.0).

## What it does

**For teachers**

- The Word template participants download, and the titles of its sections, used to recognise them in each
  uploaded file. Sections can be required.
- The document to draft: its type, its voice (who signs, to whom, in which register), its language and its
  sections, each with what it must contain and the template sections it is written from.
- Additional rules for the drafter, such as "no policy matrix, indicators or objectives". They are added to
  the fixed rules and cannot replace them.
- Optional example documents, used only as a model of structure, register and format.
- Between zero and three questions in which the participant explains decisions of their analysis before
  the draft is written. The explanations are recorded and never judged.
- A limit of change requests per attempt, a closing message and a link to the next activity.
- A report with the status of every participant (not started, template uploaded, in review, accepted), the
  number of versions and the date; and, per participant, the uploaded file, the text recognised in each
  section, the explanations, every version with its change request, and the downloads. It respects separate
  groups.
- Completion rule: the participant has accepted a draft. The activity has no grade and does not appear in
  the gradebook.

**For participants**

1. Download the template, fill it in outside Moodle and upload it (Word; PDF is also accepted).
2. Check the text recognised in each section. A required section that is missing stops here, and another
   version of the file can be uploaded.
3. Explain one or two decisions in their own words.
4. Read the draft. Where the template gave no information, the draft says `Information still required`;
   where the drafter assumed something, it says `[Assumption: …]`.
5. Ask for changes as often as the teacher allows (only what is asked changes), compare versions, go back
   to an earlier one, reject the draft and upload a new template, or accept it.
6. Download the draft as Word or PDF at any time, always with a `DRAFT` watermark and no logos or names.

The interface is a single column of steps that works with keyboard and screen reader, and announces what
happens to assistive technology.

## Installation

1. Copy this folder to `mod/aidraft` in your Moodle (in Moodle 5.1 and later, `public/mod/aidraft`).
2. Visit *Site administration > Notifications* to finish the installation.
3. Go to *Site administration > Plugins > Activity modules > AI Draft Builder* and choose the AI provider,
   its API key and its default model. Optionally list other models of that provider: each activity can
   then choose one of them in its settings.

## Configuration

**AI provider.** OpenAI (or any service that speaks its API, through the base URL, which must start with
`https://`), Anthropic or Google Gemini. Keys are stored encrypted and are never written to logs or shown
to users. Until a provider is
configured, participants cannot start.

**Example documents.** When the examples of an activity fit in the size limit (60 000 characters by
default) they are sent whole with every section. When they do not, they are split into fragments and only
the closest ones are sent: by meaning with an OpenAI or Gemini key for embeddings, by matching words
otherwise.

**Limits.** Characters read from each section of a template, tokens per answer, timeout, and AI calls per
minute per user and for the whole site.

**Privacy.** "Hide the identity of the participant in their own text" (on by default): see below.

**Cron.** The example documents are indexed in an ad hoc task. Moodle's cron must be running.

## Data sent outside the site

Each AI call sends to the configured provider: the fixed rules of the drafter; the type of document,
voice, rules and structure the teacher wrote; the example documents or fragments of them; the text of the
participant's template, their explanations and change requests; and, for a change request, the current
draft.

The plugin never sends the participant's name, e-mail address, user name, ID number or user id, nor the
name of the course or the address of the site, nor the uploaded file itself. With the privacy option on,
the participant's name, user name, ID number and e-mail address, and any other e-mail address, are also
replaced by placeholders wherever they appear in the participant's own text, and restored when the answer
arrives. A name written in a form Moodle does not hold cannot be recognised.

Example documents are sent as they are: do not upload examples with personal or confidential data.

When an embeddings service is configured and the examples are too long to send whole, that service
receives fragments of the example documents and the title and guidance of each section, never text of a
participant.

The Privacy API implementation declares all of it and supports export and deletion. The plugin deletes
nothing on a schedule: attempts stay until the activity is deleted, the course is reset or Moodle's
privacy tools delete the data of the user. See [`docs/security.md`](docs/security.md).

## Language packs

English is included in `lang/en`. Spanish (`es`) and Brazilian Portuguese (`pt_br`) are provided in
`langpacks/`, ready to be contributed to AMOS. To use them before that, copy `langpacks/lang/es` to
`lang/es` and `langpacks/lang/pt_br` to `lang/pt_br` on your site.

## Documentation

- [`docs/example-instance.md`](docs/example-instance.md): a complete example activity, with its Word
  template and a filled-in copy.
- [`docs/ai-behaviour.md`](docs/ai-behaviour.md): the rules of the drafter and how they are enforced.
- [`docs/database.md`](docs/database.md): the database schema.
- [`docs/security.md`](docs/security.md): access checks, events, personal data, what is sent outside the
  site and dependencies, for a security review.
- [`docs/decisions.md`](docs/decisions.md): design decisions.
- [`docs/reuse-analysis.md`](docs/reuse-analysis.md): what was adapted from earlier plugins.
- [`CHANGES.md`](CHANGES.md): release notes and what is pending.

## Development

Tests use a simulated AI and never call a real provider.

```
php admin/tool/phpunit/cli/init.php
vendor/bin/phpunit --testsuite mod_aidraft_testsuite

php admin/tool/behat/cli/init.php
vendor/bin/behat --config <behat dataroot>/behatrun/behat/behat.yml --tags=@mod_aidraft
```

JavaScript sources are in `amd/src`; build them with Moodle's `grunt amd`. Continuous integration runs
`moodle-plugin-ci` on Moodle 4.5 to 5.3 with PostgreSQL and MariaDB (`.github/workflows/ci.yml`).

## Plugin directory data

<!-- This block is the only place with holder data. The rows marked TODO-IDB are completed by the holder. -->

| Field | Value |
| --- | --- |
| Copyright holder | Inter-American Development Bank (IDB) |
| Maintainer | Julio Molpeceres |
| Contact | https://github.com/jmolpea/moodle-mod_aidraft/issues |
| Source control URL | https://github.com/jmolpea/moodle-mod_aidraft |
| Issue tracker URL | https://github.com/jmolpea/moodle-mod_aidraft/issues |
| Documentation URL | https://github.com/jmolpea/moodle-mod_aidraft#readme |

### Data processing in the holder's site

What a legal or privacy review of the holder's own installation needs to know. Another site that installs
the plugin makes its own choices in the site settings.

| Field | Value |
| --- | --- |
| Controller of the personal data | Inter-American Development Bank (IDB) |
| AI provider (third party) | OpenAI, through its API (`https://api.openai.com/v1`) |
| Contract with the provider | Held by the IDB: the IDB owns the API key and the data processing terms agreed with OpenAI |
| Embeddings | Automatic: with the OpenAI key, fragments of the teacher's example documents are sent to the same provider. No text of a participant is sent for embeddings |
| What the provider receives | See [Data sent outside the site](#data-sent-outside-the-site) and [`docs/security.md`](docs/security.md) |
| Identity of the participant | Not sent. The option that also hides it inside the participant's own text is on |
| Automated decisions and profiling | None: the plugin does not grade, score or rank anyone |
| Retention | Until the activity is deleted, the course is reset or the data of the user is deleted with Moodle's privacy tools |
| Region and data residency of the provider | TODO-IDB |
| Privacy contact or data protection officer | TODO-IDB |

## Licence

Copyright 2026 Inter-American Development Bank (IDB).

This program is free software: you can redistribute it and/or modify it under the terms of the GNU
General Public License as published by the Free Software Foundation, either version 3 of the License, or
(at your option) any later version. See [`LICENSE`](LICENSE).

Some files contain portions adapted from earlier GPL plugins; each of those files says so in its header
and they are listed in [`docs/reuse-analysis.md`](docs/reuse-analysis.md).
