# Reuse analysis

What `mod_aidraft` takes from `mod_criticalcoach` and from the existing RSMAX Consulting plugins, what it
does not, and why. The plugins were read; none of them was modified.

## Summary

| Need | Decision | Source |
| --- | --- | --- |
| Chat providers (OpenAI-compatible, Anthropic, Gemini), retries, timeouts, rate limits, encrypted keys | Copied from `mod_criticalcoach`; the call limiter was hardened (see point 32 of `decisions.md`) | originally `mod_airoleplay`, `mod_ailivesession` |
| Token accounting per attempt | Same design as `mod_criticalcoach` | (none) |
| Fragmenting documents, embeddings, vector storage, hybrid retrieval | Copied from `mod_criticalcoach` | originally `block_openaiagent` |
| Text extraction from DOCX (`ZipArchive`) and PDF (own reader) | Copied from `mod_criticalcoach` | originally `local_rsmaxtutor`, `block_openaiagent` |
| Background indexing task and its status box in the settings form | Copied from `mod_criticalcoach`, pointed at the example documents | (none) |
| Neutralising delimiters in user text | Adapted | `mod_airoleplay` |
| Detecting text that reads like instructions to the model (prompt injection) | Adapted, new for this plugin | `mod_airoleplay`, `mod_ailivesession` |
| Replacing the participant's name and e-mail by placeholders before a prompt | Adapted, new for this plugin | `mod_ailivesession` |
| Scripted AI provider for tests, selected by the factory under Behat | Pattern copied from `mod_criticalcoach` | originally `mod_ailivesession` |
| Report with separate groups, Privacy API, backup and restore | Structure copied from `mod_criticalcoach`, rewritten for the new tables | (none) |
| Server-decides-the-flow design, lock per attempt, web services that return the whole page state | Pattern copied from `mod_criticalcoach` | (none) |
| CI matrix and development containers | Copied from `mod_criticalcoach` | originally `mod_ailivesession` |
| Recognising the sections of a filled-in template | Written from scratch | (none) |
| Drafting section by section, change requests, versions, comparison | Written from scratch | (none) |
| Checks on what the model writes (figures, wording of the examples) | Written from scratch | (none) |
| Word file with watermark (OOXML with `ZipArchive`), PDF with watermark (TCPDF of Moodle core) | Written from scratch | (none) |
| Voice, avatar, grading, conversation engine of `mod_criticalcoach` | Not reused: this activity has none of them | (none) |
| Licence checks of the commercial plugins | Not reused, not read | (none) |

Every file with adapted code carries a second copyright line,
`@copyright <year> RSMAX Consulting (portions adapted from <plugin>)`. The list is at the end of this
document.

## What comes from `mod_criticalcoach`

`mod_criticalcoach` belongs to the same owner and already solved the infrastructure this plugin needs. The
files below were copied with the component renamed and no change of behaviour, so a fix in one plugin can be
carried to the other by comparing the two files:

- `classes/ai/`: the provider interface, the three providers, the factory, the result and exception classes.
- `classes/rag/`: chunker, embedder, embeddings, extractor, PDF reader, retriever, vector codec.
- `classes/local/log.php`, `classes/task/index_examples.php` (there `index_knowledge.php`), `reindex.php`,
  `templates/index_status.mustache`, `index.php`.

`classes/rag/indexer.php` was adapted: it indexes the file area `examples`, it has no rubric, and an
activity without examples is "ready" with no fragments, because examples are optional here.

The two plugins now hold two copies of that layer. A shared plugin (for example `local_idbai`, with the
providers, the indexing and the site settings in one place) would remove the duplication and give
administrators one place for the API key. It is proposed for a later version and was not created: it needs
a decision of the owner, because it changes how both plugins are installed.

## What comes from the RSMAX Consulting plugins directly

Two classes are new in this plugin and were adapted from RSMAX code that `mod_criticalcoach` does not use:

- `classes/local/prompt_guard.php`. `mod_airoleplay` breaks runs of delimiter characters in user text;
  `mod_ailivesession` keeps a list of patterns typical of prompt injection. Both ideas are combined: the
  text is neutralised before it is placed between delimiters, and a text that matches a pattern leaves a
  mark on the attempt and adds a reminder next to the task. Nothing is blocked.
- `classes/local/pseudonymiser.php`. `mod_ailivesession` replaces the names of the people in a session
  before sending a transcript to the model and restores them in the answer. The same approach is applied to
  the one person this plugin knows about, the participant, and extended to e-mail addresses.

Looked at and not reused:

- `mod_aiviva`: its AI client only speaks to OpenAI and sends whole PDF files to the provider.
- `local_rsmaxtutor`, `block_openaiagent`: nothing beyond what already arrived through `mod_criticalcoach`.
- The export code of the RSMAX plugins writes PDF with TCPDF in a way tied to their own reports; the Word
  and PDF writers here are new and small.

## Files with adapted code

| File | Adapted from |
| --- | --- |
| `classes/ai/api_exception.php`, `chat_provider.php`, `provider/base.php`, `provider/anthropic.php`, `provider/gemini.php` | `mod_airoleplay` |
| `classes/ai/provider/openai_compatible.php` | `mod_airoleplay`, `mod_ailivesession` |
| `classes/ai/factory.php` | `mod_ailivesession` |
| `classes/rag/chunker.php`, `embeddings.php`, `pdf_text.php`, `retriever.php`, `vector_codec.php` | `block_openaiagent` |
| `classes/rag/extractor.php` | `block_openaiagent`, `local_rsmaxtutor` |
| `classes/local/prompt_guard.php` | `mod_airoleplay`, `mod_ailivesession` |
| `classes/local/pseudonymiser.php` | `mod_ailivesession` |
| `classes/privacy/provider.php`, `backup/moodle2/*_stepslib.php` | `mod_criticalcoach` |
| `tests/fixtures/fake_chat_provider.php`, `tests/fixtures/test_helper.php`, `tests/generator/lib.php`, `tests/backup_test.php`, `tests/behat/behat_mod_aidraft.php` | `mod_criticalcoach` |

Files copied from `mod_criticalcoach` that had no RSMAX notice there (for example `classes/rag/indexer.php`,
`classes/local/log.php`, the backup task classes) carry only the notice of the owner, who is the same for
both plugins.
