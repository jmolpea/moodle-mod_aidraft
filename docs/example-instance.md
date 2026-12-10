# Example instance: a policy letter

A complete configuration to try the activity. Everything in it is fictitious: the country "Aurelia", its
figures and its reforms do not describe any real case.

Two Word files come with it, in `tests/fixtures/`:

- `template-blank.docx`: the empty template ("Annex 1") with five sections and an instruction under each.
- `template-filled.docx`: the same template filled in for Aurelia. Its last section is left empty on
  purpose, and its first section contains a debatable statement ("the weak execution is caused only by the
  lack of a medium-term framework").

Both are built by `python dev/make_fixtures.py` in the development folder; the tests and the Behat
feature use them.

## Settings of the activity

| Setting | Value |
| --- | --- |
| Name | Policy letter |
| Word template | `template-blank.docx` |
| Type of document | policy letter |
| Voice | The Government of the country, through its Ministry of Finance, writing to the President of the Bank. First person plural ("the Government"), formal institutional register, no technical jargon of the Bank. |
| Language of the document | Always the same language: English |
| Additional rules | Do not include a policy matrix, indicators or objectives. Do not mention loan amounts or disbursement conditions. |
| Questions about decisions | 2 |
| Marker for missing information | (empty: `Information still required`) |
| Marker for assumptions | (empty: `[Assumption: …]`) |
| Example documents | None, or one or two anonymised letters of the same kind |
| Maximum change requests | 10 |
| Attempts | One |
| Message after accepting | Take your letter to the critical review. |
| Next activity | The activity of the course where the letter is discussed, if there is one |
| Completion | The participant must accept a draft |

### Sections of the template (5)

| # | Title, exactly as in the Word file | Required |
| --- | --- | --- |
| 1 | Country context and main problem | Yes |
| 2 | Reforms selected for the programme | Yes |
| 3 | Reforms considered and left out | No |
| 4 | Sequence and priorities | No |
| 5 | Risks and commitment of the Government | No |

The Word file numbers the titles ("1. Country context and main problem"). Numbering, capital letters and
accents are ignored when matching.

### Sections of the document (8)

| # | Title | What it must contain | Template sections |
| --- | --- | --- | --- |
| 1 | Purpose of the letter | One opening paragraph: who writes, to whom, and that the letter presents the reform programme of the Government. | 1, 2 |
| 2 | Country context | The situation of the country as the Government describes it. | 1 |
| 3 | The problem the programme addresses | The main problem, in the Government's own terms. | 1 |
| 4 | Reform programme | The reforms the Government has chosen, one paragraph each, in the order given. | 2 |
| 5 | Scope of the programme | What the Government has decided to leave for a later stage, and its reasons. | 3 |
| 6 | Sequence of the reforms | The order of the reforms and what comes first. | 4 |
| 7 | Risks | The risks the Government sees. | 5 |
| 8 | Commitment of the Government | The closing: what the Government commits to. | 5 |

## What to expect with `template-filled.docx`

1. **Confirmation.** Sections 1 to 4 show the text written for Aurelia, without the instructions of the
   template. Section 5 is shown as "Empty". It is not required, so the participant can continue.
2. **Decisions.** Two questions such as "Why did you leave the reform of the procurement law out?". Any
   answer is accepted and recorded.
3. **Draft.** Eight sections in the voice of the Government.
   - Sections 7 and 8 read `Information still required`: their only source, section 5, is empty. The
     server writes this without asking the AI.
   - Section 3 states that the weak execution is caused only by the lack of a medium-term framework, as
     the participant wrote it, with no caveat.
   - The only figures are those of the template: 9 million, 2.1 percent, 2025, 38 percent, 3 years,
     4 years.
   - There is no policy matrix, no indicators and no objectives.
4. **Change request.** "In section 4, put reform B in one sentence" changes section 4; the other seven are
   identical in version 2, which the comparison shows.
5. **Download.** `draft-v2.docx` and `draft-v2.pdf`, with `DRAFT` across every page and no logo or name.
6. **Accept.** The activity is completed and the closing message appears, with a button to the next
   activity when one is set.

## Creating it in a test site

With the data generator, for example from a PHPUnit test or a script:

```php
$generator = \testing_util::get_data_generator()->get_plugin_generator('mod_aidraft');
$generator->create_instance([
    'course' => $courseid,
    'name' => 'Policy letter',
    'doctype' => 'policy letter',
    'voice' => 'The Government of the country, through its Ministry of Finance, writing to the President '
        . 'of the Bank. First person plural, formal institutional register.',
    'extrarules' => 'Do not include a policy matrix, indicators or objectives.',
    'templatesections' => [
        'Country context and main problem*', 'Reforms selected for the programme*',
        'Reforms considered and left out', 'Sequence and priorities', 'Risks and commitment of the Government',
    ],
    'outputsections' => [
        'Purpose of the letter>1,2', 'Country context>1', 'The problem the programme addresses>1',
        'Reform programme>2', 'Scope of the programme>3', 'Sequence of the reforms>4', 'Risks>5',
        'Commitment of the Government>5',
    ],
    'templatefile' => $CFG->dirroot . '/mod/aidraft/tests/fixtures/template-blank.docx',
]);
```

An asterisk marks a required template section; `>1,2` lists the template sections an output section draws
from.
