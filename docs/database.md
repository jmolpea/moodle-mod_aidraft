# Database

Nine tables, defined in `db/install.xml`. Every table has `id` as primary key; the keys below are foreign
keys, which Moodle also indexes.

```
aidraft ─┬─ aidraft_template_sections ─┐
         ├─ aidraft_output_sections ───┴─ aidraft_output_sources
         ├─ aidraft_chunks
         └─ aidraft_attempts ─┬─ aidraft_answers
                              ├─ aidraft_decisions
                              └─ aidraft_versions
```

## Configuration

### `aidraft`: one row per activity

| Field | Type | Meaning |
| --- | --- | --- |
| `course` | int, FK `course` | Course of the activity |
| `name`, `intro`, `introformat` | | Standard activity fields |
| `doctype` | char 255, null | Kind of document that is drafted, such as "policy letter" |
| `voice` | text, null | Who signs the document, to whom and in which register |
| `extrarules` | text, null | Rules of this activity, added to the fixed rules |
| `decisionquestions` | int, default 2 | Decisions the participant explains before the draft, 0 to 3 |
| `pendingmarker` | char 255, null | Text written where information is missing; empty uses the default |
| `assumptionmarker` | char 255, null | Text that marks an assumption; empty uses the default |
| `maxrevisions` | int, default 10 | Change requests per attempt, 0 for no limit |
| `langmode` | char 20 | `fixed` or `participant` |
| `fixedlang` | char 30 | Language code when `langmode` is `fixed` |
| `disclaimer` | text, null | Notice shown on every step |
| `maxattempts` | int, default 1 | 1 for a single attempt, 0 for unlimited |
| `closingmessage` | text, null | Text shown when a draft is accepted |
| `nextcmid` | int, default 0 | Course module linked as the next step, 0 for none |
| `aimodel` | char 100, null | Model of the AI provider for this activity; empty for the default model of the site |
| `completionaccepted` | int 1 | Completion rule: the participant accepted a draft |
| `indexstatus` | char 20 | State of the example documents: `pending`, `ready` or `error` |
| `indexerror` | text, null | Message of the last indexing error |
| `indexhash` | char 40, null | Hash of the indexed examples, to detect changes |
| `timeindexed`, `timecreated`, `timemodified` | int | Timestamps |

There is no grade field: the activity is not graded.

### `aidraft_template_sections`: sections of the template the participant fills in

| Field | Type | Meaning |
| --- | --- | --- |
| `aidraftid` | int, FK `aidraft` | Activity |
| `title` | char 255 | Title as it appears in the Word template |
| `required` | int 1 | Whether the participant must fill it in |
| `sortorder` | int | Position |

### `aidraft_output_sections`: sections of the document the AI drafts

| Field | Type | Meaning |
| --- | --- | --- |
| `aidraftid` | int, FK `aidraft` | Activity |
| `title` | char 255 | Title in the draft |
| `guidance` | text, null | What the section must contain |
| `sortorder` | int | Position |

### `aidraft_output_sources`: which template sections feed which output section

| Field | Type | Meaning |
| --- | --- | --- |
| `outputsectionid` | int, FK `aidraft_output_sections` | Section of the document |
| `templatesectionid` | int, FK `aidraft_template_sections` | Section of the template it draws from |

An output section without rows here draws from the whole template.

### `aidraft_chunks`: fragments of the example documents

| Field | Type | Meaning |
| --- | --- | --- |
| `aidraftid` | int, FK `aidraft` | Activity |
| `document` | char 255 | File name |
| `position` | int | Order of the fragment in its document |
| `content` | text | Text of the fragment |
| `embedding` | text, null | Vector as base64 of packed 32-bit floats; null when fragments are matched by words |
| `embeddingmodel` | char 100, null | Model that produced the vector |
| `timecreated` | int | Timestamp |

Rebuilt from the files of the `examples` area; never backed up.

## Participant data

### `aidraft_attempts`: attempts of the participants

| Field | Type | Meaning |
| --- | --- | --- |
| `aidraftid` | int, FK `aidraft` | Activity |
| `userid` | int, FK `user` | Participant |
| `attempt` | int | Attempt number of the user in the activity |
| `status` | char 20 | `inprogress` or `accepted` |
| `phase` | char 20 | `upload`, `confirm`, `pendingquestions`, `decisions`, `pendingdraft`, `review` or `accepted` |
| `wholetext` | int 1 | 1 when no section title was recognised and the whole text is used |
| `flagged` | int 1 | 1 when a text of the participant looked like instructions to the AI |
| `lang` | char 30 | Language of the document |
| `acceptedversionid` | int, null, FK `aidraft_versions` | The accepted version |
| `tokensin`, `tokensout` | int | Tokens used by the AI calls of the attempt |
| `timestarted`, `timeaccepted`, `timemodified` | int | Timestamps |

The phases whose name starts with `pending` mean the AI owes something: the page asks the server for it,
one piece per request.

### `aidraft_answers`: what the participant wrote in each section of the template

| Field | Type | Meaning |
| --- | --- | --- |
| `attemptid` | int, FK `aidraft_attempts` | Attempt |
| `templatesectionid` | int, null, FK `aidraft_template_sections` | Section; null for the whole text |
| `title` | char 255, null | Title of the section when the template was read; null for the whole text |
| `content` | text, null | Text recognised under the title |
| `found` | int 1 | Whether the title was recognised in the uploaded file |
| `sortorder` | int | Position |

Replaced when the participant uploads another version of the template in the same attempt. The uploaded
file itself is in the file area `submission`, item id = attempt id.

### `aidraft_decisions`: questions about decisions, and the explanations

| Field | Type | Meaning |
| --- | --- | --- |
| `attemptid` | int, FK `aidraft_attempts` | Attempt |
| `questionnumber` | int | Order of the question |
| `question` | text | Question asked |
| `explanation` | text, null | What the participant answered, as written |
| `timecreated`, `timeanswered` | int | Timestamps |

### `aidraft_versions`: every version of the draft of an attempt

| Field | Type | Meaning |
| --- | --- | --- |
| `attemptid` | int, FK `aidraft_attempts` | Attempt |
| `version` | int | Version number inside the attempt, from 1 |
| `origin` | char 20 | `initial`, `change` (a change request), `reupload` (a new template) or `restore` (copy of an earlier version) |
| `request` | text, null | Change request that produced the version |
| `note` | text, null | What the drafter said about a request it did not apply in full |
| `baseversion` | int, null | Number of the version it was changed or restored from |
| `content` | text | JSON list of sections: `title`, `text` and `warnings` (figures to check) |
| `status` | char 20 | `generating` (sections still being written), `draft` or `accepted` |
| `timecreated`, `timemodified` | int | Timestamps |

Versions are never updated once complete, except for the status of the one that is accepted. Nothing
deletes a version short of deleting the attempt.

## File areas

| Area | Item id | Content | Who can download |
| --- | --- | --- | --- |
| `intro` | 0 | Files of the description | Anyone who can view the activity |
| `template` | 0 | The empty Word template | Anyone who can view the activity |
| `examples` | 0 | Example documents | Those who can manage the activity |
| `submission` | attempt id | The filled-in template of a participant | The participant; teachers with the report capability and, with separate groups, a group in common |

## Backup, reset and privacy

- A backup holds the activity, its sections and their links, the template and the examples. With user
  data it also holds attempts, answers, decisions, versions and uploaded files. Fragments are indexed again
  after a restore, and the link to the next activity is pointed to its restored copy.
- Course reset deletes all attempts when the option is ticked.
- The Privacy API exports and deletes attempts with everything under them, and declares the AI provider as
  an external location that receives the template text, the explanations and the change requests.

## Upgrades

`db/upgrade.php` holds one savepoint, for the first version. Schema changes of later versions are added
there, each ending in `upgrade_mod_savepoint()`.
