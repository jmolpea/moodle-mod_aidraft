# Changes

## 0.1.0 (2026121001), alpha

First version.

- Activity without grade (`MOD_PURPOSE_CONTENT`, resource archetype) with one completion rule: the
  participant has accepted a draft.
- Settings: Word template and its sections (optionally required); type, voice, language and sections of
  the document, with the template sections each one is written from; additional rules; questions about
  decisions (0 to 3); markers for missing information and for assumptions; example documents; limit of
  change requests; attempts; closing message and next activity.
- Participant flow: upload the template (Word or PDF), confirm the recognised sections, explain decisions,
  review the draft, ask for changes, compare versions, go back to a version, reject and upload again,
  accept.
- Drafting section by section, with progress on screen and recovery after a failed call.
- Server checks on what the AI writes: figures not given by the participant, and figures or wording taken
  from the example documents.
- Download as Word and PDF, always with a `DRAFT` watermark, with no logos or names.
- Report for teachers with status, versions and date per participant and the full detail of each attempt;
  separate groups respected. Capability `mod/aidraft:viewreports`.
- AI providers: OpenAI-compatible, Anthropic and Google Gemini, with encrypted keys, rate limits per user
  and per site, and token accounting per attempt. Default model per site; each activity can choose
  another one from a list set by the administrator.
- Privacy: no identifiers in prompts; optional replacement of the participant's name and e-mail addresses
  in their own text; Privacy API that declares every field kept about a participant, with export and
  deletion. Evidence for a security review in `docs/security.md`.
- Protection against prompt injection in templates, explanations and change requests.
- Events: activity viewed, attempt started, draft version generated (also when an earlier version is
  brought back), draft accepted, report viewed, attempt of a participant viewed, draft downloaded.
- The address of an OpenAI-compatible service must start with `https://`; any other is refused and
  nothing is sent to it.
- Backup and restore with and without user data.
- Strings in English; Spanish and Brazilian Portuguese in `langpacks/`.
- PHPUnit and Behat tests with a simulated AI; GitHub Actions workflow with `moodle-plugin-ci`.

### Known limits

- The checks on the AI's output catch figures and copied wording. An invented fact written without numbers
  is not detected; the participant is responsible for reviewing every draft.
- Scanned PDFs and password-protected files cannot be read.
- Tables, images, footnotes and text boxes of an uploaded template are not read; only its paragraphs.
- The draft is plain text with headings, paragraphs and simple lists. It has no tables.

## Pending for version 2

- Drafting in the background (ad hoc task) with a notification, for documents too long to wait for on
  screen.
- Editing the draft by hand in the browser, with the edit stored as a version.
- Tables in the draft and in the Word and PDF files (a policy matrix when the teacher wants one).
- Reading tables and content controls of the uploaded template.
- A teacher's own Word file as the layout of the downloaded draft (fonts, margins, numbering).
- Change requests on a selected passage instead of free text.
- Usage report for administrators (tokens per activity and per month).
- Bulk download of the accepted drafts of a group.
- Mobile app support.
