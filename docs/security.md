# Security and privacy

Evidence for a security review of `mod_aidraft`, file by file. It follows the OWASP Top 10:2025 and the
nine practices of the Moodle security guidelines, and ends with the inventory of personal data.

Version reviewed: 0.1.0 (2026121001).

## Surface

The plugin has no CLI scripts, no web hooks, no scheduled tasks, no public page and no token of its own.
Every entry point needs a Moodle session.

### Pages

| Script | Session and context | Capability | Other checks | Event |
| --- | --- | --- | --- | --- |
| `view.php` | `require_login($course, true, $cm)` | `mod/aidraft:view`; `mod/aidraft:submit` to upload | the upload is a Moodle form (sesskey) | `course_module_viewed`, `attempt_started` |
| `index.php` | `require_course_login($course)` | none beyond access to the course | lists only the activities the user can see | `course_module_instance_list_viewed` |
| `report.php` | `require_login($course, false, $cm)` | `mod/aidraft:viewreports` | separate groups: `report::can_see_user()` per row | `report_viewed` |
| `attempt.php` | `require_login($course, false, $cm)`, context taken from the attempt | `mod/aidraft:viewreports` | separate groups: `report::can_see_user()` | `attempt_viewed` |
| `download.php` | `require_login($course, false, $cm)`, context taken from the version | `mod/aidraft:view`; `mod/aidraft:viewreports` when the draft is not the user's own | separate groups; `format` checked against `docx` and `pdf` | `draft_downloaded` |
| `reindex.php` | `require_login($course, false, $cm)` | `moodle/course:manageactivities` | `require_sesskey()` | none: it changes no data of any person |

The course module is always resolved from the record asked for (`get_course_and_cm_from_instance()` or
`get_course_and_cm_from_cmid($id, 'aidraft')`), never from a second parameter, so an id of another
course is checked against its own context.

### Web services (`db/services.php`, `classes/external/`)

All nine are AJAX-only, need a session and a sesskey (Moodle's AJAX layer), and start with
`helper::check()`: it loads the attempt, calls `validate_context()` on the context of its activity,
requires the capability and refuses any attempt that is not the caller's own
(`error_notyourattempt`). Teachers never use them.

| Service | Type | Capability |
| --- | --- | --- |
| `mod_aidraft_get_state`, `mod_aidraft_compare_versions` | read | `mod/aidraft:view` |
| `mod_aidraft_generate`, `_confirm_sections`, `_back_to_upload`, `_submit_explanations`, `_request_change`, `_restore_version`, `_accept_draft` | write | `mod/aidraft:submit` |

Every write runs inside a lock per attempt (`drafter::locked()`), and each action checks the phase of
the attempt (`drafter::require_phase()`), so a call out of turn is refused.

### Files (`aidraft_pluginfile()` in `lib.php`)

| Area | Who downloads it |
| --- | --- |
| `template` | `mod/aidraft:view` |
| `examples` | `moodle/course:manageactivities` |
| `submission` | its participant; anyone else needs `mod/aidraft:viewreports` and, with separate groups, a shared group. The attempt must belong to the activity of the context. |

Uploads go through Moodle file managers with fixed types and sizes (`aidraft_*_options()`): `.docx`
for the template, `.docx` and `.pdf` for the participant, `.pdf`, `.docx`, `.txt` and `.md` for the
examples, 25 MB each. Files are only read: `rag/extractor.php` reads `word/document.xml` (at most 16 MB)
with regular expressions, not an XML parser, so there are no external entities; `rag/pdf_text.php`
inflates streams with a cap. Nothing uploaded is executed, included or passed to a shell.

### Background

One ad hoc task, `task/index_examples.php`: reads the example documents of an activity and stores their
fragments. It takes no input from a participant.

## OWASP Top 10:2025

| Category | How the plugin answers it |
| --- | --- |
| A01 Broken Access Control | Tables above. Ownership of an attempt is checked on the server in every service, download and file. Tests: `tests/external/services_test.php` (`test_an_attempt_belongs_to_its_participant`, `test_someone_outside_the_course_is_refused`), `tests/integration_test.php` (groups, files). |
| A02 Security Misconfiguration | No diagnostic page. Errors of the AI provider are never shown: the participant gets a fixed message and the detail goes to the server log (`local/log.php`). The only option that relaxes anything, sending the participant's identity as written in their own text, is off by default (`pseudonymise` = 1). Capabilities carry `RISK_PERSONAL` (`viewreports`) and `RISK_XSS` (`addinstance`). |
| A03 Software Supply Chain | No Composer or npm dependency, no bundled library, no `thirdpartylibs.xml` needed, nothing downloaded or executed at run time. PDF output uses the TCPDF of Moodle core; Word output and the reading of Word and PDF files are the plugin's own code. JavaScript uses only core AMD modules. Code adapted from earlier plugins is listed in `docs/reuse-analysis.md`. |
| A04 Cryptographic Failures | API keys are stored with `admin_setting_encryptedpassword` and `\core\encryption`; none is in the code or in the repository. A key that cannot be decrypted is never sent. Requests use Moodle's `curl` class with certificate verification on (the plugin sets no `SSL_VERIFY*` option). The address of an OpenAI-compatible service must start with `https://`: `openai_compatible::base_url()` refuses any other and nothing is sent. Keys travel in headers, never in a URL. The one `sha1()` (`rag/indexer.php`) only detects that the example files changed; it protects nothing. |
| A05 Injection | No superglobal is read; every parameter is typed (`required_param`, `optional_param`, `external_value`). All SQL goes through the DML API with placeholders; the only fragments placed in a query come from `$DB->get_in_or_equal()`. No `exec`, `shell_exec`, `system`, `eval` or `unserialize`. Templates use `{{ }}` only, never `{{{ }}}`; the JavaScript renders through `core/templates`. Text for the AI: `local/prompt_guard.php` and `docs/ai-behaviour.md`. |
| A06 Insecure Design | The server decides the whole flow and the AI only writes text. The AI is called before anything is written, so a failure leaves the attempt as it was. Limits: calls per user and per site per minute, characters per template section, 4 000 characters per explanation or request, change requests per attempt. Nothing a participant can do deletes data: rejecting a draft keeps every version. Course reset and deletion of the activity use Moodle's own confirmations. |
| A07 Authentication Failures | No token, key or link replaces the session. Downloads are generated per request for the logged-in user. |
| A08 Software or Data Integrity | No web hook and no import other than Moodle's backup and restore. The answer of the AI is treated as data: JSON is decoded and checked (`drafter::changes_from()`), sections not named in a change are copied from the server's copy, and `local/draft_guard.php` checks figures and copied wording. |
| A09 Logging and Alerting | Events below. Failures of the AI service are written to the server log without keys or participant text. |
| A10 Exceptional Conditions | Writes of more than one row are in transactions (`attempts::submit_template()`, `drafter::accept()`, `write_questions()`, `write_next_section()`, `indexer::index()`). The services catch only `moodle_exception`, log what is not the plugin's own and return the unchanged state with a message. A failed indexing is stored in the activity (`indexstatus`, `indexerror`), shown to its teachers and written to the task log. Tests: `test_ai_failure_loses_nothing`, `test_ai_failure_is_shown_without_its_detail_and_can_be_retried`. |

## Moodle security guidelines

1. **Authenticate the user.** Every page calls `require_login()` or `require_course_login()` before
   reading data; services go through `validate_context()`.
2. **Verify course and module access.** Pages pass the course and the course module to
   `require_login()`; the module is always looked up as an `aidraft` module.
3. **Check permissions.** One capability per kind of action: `view`, `submit`, `viewreports`, and
   `moodle/course:manageactivities` for the examples and the indexing.
4. **Don't trust any input.** Typed parameters only. Free text of a participant (`request`,
   `explanations`) is declared `PARAM_RAW` in the service, because `PARAM_TEXT` would reject a text with a
   `<` in it, and is cleaned with `clean_param(..., PARAM_TEXT)` and cut to 4 000 characters before use.
   Form fields of the teacher are `PARAM_TEXT`. Changes of state need a sesskey.
5. **Clean and escape before output.** Names go through `format_string()`, the introduction through
   `format_module_intro()`, everything else through Mustache escaping. The plugin stores and shows plain
   text only; it has no rich-text field besides the standard introduction.
6. **Escape before storing.** DML API and placeholders only.
7. **Shell commands.** None.
8. **Log every request.** Events:

   | Event | When | About whom (`relateduserid`) |
   | --- | --- | --- |
   | `course_module_viewed` | the activity is opened | |
   | `course_module_instance_list_viewed` | the list of activities of a course | |
   | `attempt_started` | a participant uploads their first template | the participant |
   | `draft_generated` | a version of a draft is ready: first draft, change request, new upload or a version brought back | the participant |
   | `draft_accepted` | the participant accepts a draft | the participant |
   | `report_viewed` | a teacher opens the report | |
   | `attempt_viewed` | a teacher reads the attempt of a participant | the participant |
   | `draft_downloaded` | a version is downloaded as Word or PDF, by anyone | the participant |

9. **Other good practice.** Classes take typed arguments and return typed values; the only globals are
   Moodle's own (`$DB`, `$CFG`, `$USER`, `$PAGE`, `$OUTPUT`). Text is handled with `core_text` and
   Unicode regular expressions; byte functions are used only on bytes (PDF streams, vectors, JSON
   delimiters). Tests cover accents, three languages and hostile text (`tests/guards_test.php`,
   `tests/sections_test.php`).

## Personal data

### What is stored

| Where | What | Declared in `privacy/provider.php` |
| --- | --- | --- |
| `aidraft_attempts` | user id, number, state and step of the attempt, language, flag of a possible prompt injection, accepted version, token counts, dates | every field |
| `aidraft_answers` | the text the participant wrote in each section of the template | every field |
| `aidraft_decisions` | the questions asked and the participant's explanations | every field |
| `aidraft_versions` | every version of the draft, the change request and the note of the drafter | every field |
| file area `submission` | the file the participant uploaded | `core_files` link |

The plugin keeps no copy of the name, e-mail address, user name, ID number or IP address of anyone, no
user preference, no analytics and no profile. Nothing is graded and no decision about a person is taken
automatically: the AI writes a draft that its author reads, changes and accepts or rejects.
`aidraft_chunks` holds fragments of the teacher's example documents, not data of participants.

A test (`tests/security_test.php`, `test_every_field_about_a_participant_is_declared`) compares the
columns of the four tables with the declaration, so a column added later cannot be left out.

### Export and deletion

`privacy/provider.php` implements the metadata, the plugin and the user-list providers: export of
everything above with the uploaded file, deletion for one user, for a list of users and for a whole
context. Deleting the activity (`aidraft_delete_instance()`) and resetting the course
(`aidraft_reset_userdata()`) delete the same rows and files. Tests: `tests/privacy/provider_test.php`,
`tests/integration_test.php` (`test_deleting_the_activity_removes_everything`).

### Retention

The plugin does not delete data on a schedule. Attempts stay until the activity or the course is
deleted, the course is reset, or the data of the user is deleted through Moodle's privacy tools
(data requests, or the retention periods of the Data privacy plugin, which call the deletion above).
The site that installs the plugin sets those periods.

### Sent outside the site

| To | When | What | Never |
| --- | --- | --- | --- |
| The AI provider chosen by the administrator: OpenAI or a service with its API, Anthropic, or Google Gemini | each question about decisions, each section of a draft, each change request | the teacher's settings for the document, the example documents or fragments of them, the text of the participant's template, their explanations and change requests, and the draft being changed | name, e-mail address, user name, ID number, user id, IP address, course, address of the site, the uploaded file itself |
| The embeddings service (OpenAI or Gemini), only when one is configured and the examples do not fit whole | when the examples are indexed, and once per section drafted | fragments of the example documents; the title and the guidance of the section, written by the teacher | any text or identifier of a participant |

With the site option "Hide the identity of the participant in their own text" (on by default), the
participant's name, user name, ID number and e-mail address, and any other e-mail address, are replaced
by placeholders in their own text before it is sent (`local/pseudonymiser.php`). A person named in a way
Moodle does not hold cannot be recognised, and example documents are sent as they are.

Which provider is used, under which contract and in which region is decided by the site: the plugin
talks only to the address and with the key the administrator enters. The choices of the holder's own site
are in the README, under "Data processing in the holder's site". Calls are made over HTTPS with the
official REST APIs; there is no SDK.

## Dependencies and integrations

| Component | Version | Purpose | Maintained by |
| --- | --- | --- | --- |
| Moodle | 4.5 to 5.3 | platform | the site |
| TCPDF | the one shipped with Moodle core | PDF download | Moodle |
| PHP extensions `zip`, `zlib`, `mbstring`, `curl`, `json` | those Moodle requires | reading and writing Word and PDF files, HTTP | the site |
| AI provider REST API | chat completions (OpenAI-compatible), Messages (Anthropic), `generateContent` (Gemini) | drafting | the provider chosen by the administrator |
| Embeddings REST API, optional | OpenAI `embeddings`, Gemini `batchEmbedContents` | choosing fragments of long example documents | the provider chosen by the administrator |

No other plugin is required and none is called.
