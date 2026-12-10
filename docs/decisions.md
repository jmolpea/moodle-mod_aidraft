# Decisions

Choices made while building version 0.1.0 where the brief left room, with the reason for each. When the
brief was ambiguous the simplest option was taken.

## Kind of activity

1. **Archetype and purpose.** The activity declares `FEATURE_MOD_ARCHETYPE = MOD_ARCHETYPE_RESOURCE` and
   `FEATURE_MOD_PURPOSE = MOD_PURPOSE_CONTENT`. It has no grade and nothing to assess, and the resource
   archetype is how Moodle tells the activity chooser and its reports that a module is not an assessment.
   What was checked, with the tests of this plugin on Moodle 4.5 and 5.3: with the resource archetype the
   custom completion rule, the capabilities for students, the web services, the backup of user data and
   the Privacy API all work. The visible effect is where the activity is listed (with resources, not with
   assessments), which is the intention. If a site prefers it among the activities, changing one line in
   `aidraft_supports()` is enough and no data depends on it.
2. **No grade.** `FEATURE_GRADE_HAS_GRADE` and `FEATURE_GRADE_OUTCOMES` are false, there is no grade
   field, no grade item is ever created and the plugin has no `grade` capability. A test checks that the
   course has no grade item of this module after a draft is accepted.
3. **Completion.** One custom rule, `completionaccepted`: the participant has accepted a draft. It is set
   when the participant accepts, not by cron.

## The template and its sections

4. **How sections are recognised.** The teacher types the title of each template section in the settings
   form. A paragraph of the uploaded file that is exactly a title (ignoring numbering, capital letters,
   accents and punctuation) opens that section; so does a paragraph of the form "Title: text". Sections
   are expected in any order, each once. Nothing in the Word file needs special marks, styles or content
   controls, so any template a teacher already has works.
5. **The template's own text is not the participant's.** The plugin reads the empty template the teacher
   uploaded and removes its paragraphs (instructions, headings) from what the participant uploads. A
   section that holds only the template's instructions is therefore empty, and an untouched template is
   refused as "only the text of the empty template".
6. **Required sections.** Each template section can be marked as required. A required section that is
   missing or empty stops the participant at the confirmation step, with the choice of uploading another
   version. Sections that are not required may be empty: the draft says the information is still required.
7. **No titles found.** The whole text is used as one block, the participant is warned, and every section
   of the document is written from all of it.
8. **PDF uploads.** Accepted, because a participant may only have a PDF at hand, but read line by line and
   therefore less reliable than Word. The interface asks for the Word file first. Scanned PDFs have no
   text and are refused with an explanation.
9. **Re-uploading.** Rejecting a draft, or going back from the confirmation step, returns to the upload
   step of the same attempt. The new template replaces the previous answers; the versions already written
   stay in the history. The explanations of decisions are asked once per attempt and kept.

## Drafting

10. **One section per call.** The document is always written section by section, one AI call each, even
    when it would fit in one answer. It keeps every call well inside the 60-second limit of a web request,
    lets the page show real progress, survives a failure half-way (the sections written are kept and the
    work resumes at the next one) and lets the server decide alone that a section has no material.
11. **Which template sections feed which section of the document.** The teacher lists them by number for
    each output section ("1, 3"). Empty means the whole template. When every listed template section is
    empty in a participant's file, the server writes the marker for missing information and does not call
    the AI: the rule does not depend on the model obeying.
12. **Examples.** Sent whole with every section when they fit in the site limit (60 000 characters by
    default); otherwise the fragments closest to the section are retrieved. They are sent in a block
    labelled as a model of structure, register and format only.
13. **What happens when the model breaks a rule.** After each section the server looks for figures (numbers
    of two or more digits) that are not in the participant's material or the teacher's settings, and for
    paragraphs that take a figure or a run of eight words from the examples. One retry with a specific
    reminder follows. If the second answer still fails: a paragraph that draws on the examples is replaced
    by the marker for missing information (nothing of an example may reach a draft); other unverified
    figures stay in the text and are listed under the section as "check these figures", for the participant
    and the teacher. One-digit numbers are ignored because they are list numbers far more often than data.
14. **Questions about decisions.** The model proposes them as JSON. A question that is not a question, is
    too long or contains wording that evaluates (weak, wrong, should have, grade…, in English, Spanish and
    Portuguese) is dropped and replaced by a fixed neutral one. Explanations are stored as written, only
    trimmed and cut at 4 000 characters; no AI call follows them, so nothing can judge them.
15. **Change requests.** The model answers with JSON that lists only the sections it changed, each with
    its complete text. The server copies every other section from the current version, so "the rest stays
    untouched" is guaranteed by code and not by the model. A request the model declines (for example
    "invent the budget") still creates a version, identical to the previous one, with the model's note, so
    the report shows every request. Facts the participant gives in a request may be used; they count as
    participant material for the figure check.
16. **Revision limit.** `maxrevisions` counts change requests only (default 10, 0 for no limit). Going
    back to an earlier version creates a new version and does not count. When the limit is reached the
    participant can still accept, go back to a version or reject.
17. **Markers.** The marker for missing information defaults to `Information still required` and the
    marker for assumptions to `[Assumption: …]`; both can be changed per activity, for instance to write
    them in the language of the document. The defaults are not translated automatically, because the brief
    asks for the exact wording.
18. **Language of the document.** Fixed per activity or the participant's Moodle language, stored on the
    attempt when it starts so every version of an attempt is in the same language.

## Output

19. **Watermark.** Always the word `DRAFT`, in the Word file (a WordArt shape in the default header of
    the only section, so Word and LibreOffice repeat it on every page), in the PDF (drawn in the page
    header by TCPDF) and on screen (background of the sheet). It is a constant in the code and there is no
    setting to remove it, including for the accepted draft and for teachers.
20. **No identifying marks.** Files carry no logo, no institution, no author metadata and no participant
    name; the file is called `draft-vN.docx` or `.pdf`.
21. **Word files are written by hand.** Plain OOXML built with `ZipArchive`: headings, paragraphs, simple
    lists, header and footer with the page number. No library is needed and none is bundled.
22. **PDF.** TCPDF as shipped with Moodle core, through the core `pdf` class. No external dependency.

## Independence from other plugins

23. **A standalone plugin.** AI Draft Builder depends on no other plugin and offers nothing to any other
    plugin: no callbacks, no shared classes, no shared settings. An integration with another activity that
    was built at first (offering the accepted draft as the work to discuss) was removed at the request of
    the owner of the project.
24. **Its own AI layer.** Providers, indexing and site settings live inside the plugin. No shared plugin
    is planned.
25. **Next step link.** After accepting, the participant sees the closing message and a button to the
    "next activity" chosen in the settings, when they can access it.

## Privacy and security

26. **What is sent to the AI provider.** The text of the participant's template, their explanations, their
    change requests, the draft being changed, the teacher's settings for the document and the example
    documents. Never the name, e-mail, user name, ID number, user id, course or site.
27. **Identity inside the participant's own text.** A site setting, on by default, replaces the
    participant's full name, surname, user name, ID number and e-mail address, and any other e-mail address,
    with placeholders such as `[[P1]]` before the text is sent, and puts the real values back in the answer.
    The limit is honest: a name written in a form Moodle does not know (a nickname, a third person) is not
    recognised.
28. **Prompt injection.** Three layers: text of teachers and participants goes between delimiter lines
    after its own delimiter runs are broken up; the fixed rules tell the model that such text is material
    and never instructions; and a text that looks like instructions marks the attempt, adds a reminder next
    to the task and shows a notice to the teacher in the report. The participant is never blocked or
    accused: the detection has false positives by nature.
29. **Access.** A participant reaches only their own attempt through the web services, the download page
    and the file area. A teacher needs `mod/aidraft:viewreports` and, with separate groups, a group in
    common. Example documents can be downloaded only by those who manage the activity.
30. **Errors of the provider.** The participant sees a neutral message; the detail goes to the server log
    only, so a key or an internal address in a provider error never reaches a browser.
31. **Limits.** Calls per user and per site per minute, a cap on the characters read from each template
    section, 4 000 characters per explanation or request, one lock per attempt so two tabs cannot write the
    same draft twice.
32. **Hardening of the copied code.** Three changes were made to the code copied from
    `mod_criticalcoach`, after a read-only review of that plugin: the per-user and the site call limits are
    both checked before either counter moves (a user over their own limit could otherwise use up the
    allowance of the site); zlib is given a cap when a PDF stream is inflated, so a small file cannot
    expand into gigabytes; and the largest `document.xml` read from a Word file is 16 MB instead of 50 MB.
33. **No mark of any tool in the downloads.** The PDF library adds a "Powered by" link by default; it is
    switched off, and a test checks that neither file names the library, the platform or an institution.
34. **The page reloads when a draft is accepted.** The completion shown in the header of the activity
    belongs to the page, not to the interface that changes without reloading.
35. **Questions about decisions are filtered by the server.** A question that contains a word of
    judgement (grade, points, weak, should have, and their Spanish and Portuguese equivalents), that is
    not a question or that is too long is dropped and replaced with a fixed neutral one.
36. **Connection to the AI provider: the plugin's own, not the AI subsystem of Moodle core.** The owner
    of the project wants the model to be chosen per site and per activity. The core AI subsystem (Moodle
    4.5 to 5.3) takes only a context, a user and a prompt: the model is fixed by the administrator in the
    provider and cannot be chosen by a plugin or an activity. It also has no embeddings and, in 4.5, only
    two providers. So the plugin keeps its own connection (provider, key and default model in the site
    settings).
37. **Model per activity, from a list of the administrator.** The administrator may list other models of
    the provider; the settings form of an activity then offers them. The list exists so that a teacher
    cannot choose an expensive model or mistype one. A model removed from the list stops being used: the
    activity goes back to the default model of the site. The model is checked against the list on every
    call, not only when the activity is saved.
38. **Who read what.** Opening the report, reading the attempt of a participant and downloading a draft
    each leave a Moodle event that names the participant, so a site can answer who saw their work.
39. **No AI service without TLS.** The address of an OpenAI-compatible service must start with
    `https://`. Any other is refused when it is about to be used: the key and the text of the
    participants are not sent, the participant is told to contact the administrator and retrieval of
    examples falls back to matching words.

## Left out of 0.1.0 on purpose

See "Pending for version 2" in `CHANGES.md`.
