# Forum overall comments (local_forumoverallcomments)

Moodle's whole forum grading gives a learner one grade for all their contributions to a forum, but the forum's grader
has no overall comment. With simple direct grading there's no feedback at all; a rubric or marking guide only has
remarks against each criterion. (See [MDL-77615](https://tracker.moodle.org/browse/MDL-77615).)

This plugin adds an **Overall comment** box to the forum's grader.

## What it does

- **In the grader:** an *Overall comment* box under the grade, whatever the grading method: simple direct grading
  (points or scale), rubric or marking guide. It saves a moment after the marker stops typing, and when they leave
  the box, with a *Saved* note under it. It goes with the learner shown: moving to the next learner loads theirs.
- **Where it's kept:** as the learner's gradebook feedback for the forum's whole forum grade. So the learner sees it
  in their grades, and anything that reads gradebook feedback (the grader report, exports, evidence and audit tools
  such as Evidence Reporter) sees it too. Nothing is stored anywhere else.
- **For the learner:** under the grade in the forum's **View grades**, once the grade is visible to them in the
  gradebook (hidden grades keep the comment hidden too).
- **Grades and comments are separate:** saving a grade in the grader never changes the comment (the forum doesn't
  write gradebook feedback), and saving the comment never changes the grade. A comment can be written before the
  grade.
- **Gradebook rules apply:** a locked grade can't be commented on (the box says so). A grade changed by hand in the
  gradebook keeps its grade and takes the comment.
- **Who can write it:** anyone who can grade that learner in the forum (*mod/forum:grade*, with separate groups
  respected). Each save is logged (*Overall forum comment saved*: who, for which learner, in which forum).

The box is plain text. A comment written with formatting in the gradebook shows in the box as plain text (words, line
breaks and list items kept) and is saved as plain text if it's changed there.

## Setting

*Site administration > Plugins > Local plugins > Forum overall comments*: **Overall comment in whole forum grading**,
on by default. Turn it off to remove the box; comments already saved stay in the gradebook.

## How it works, and what to check on upgrade

Moodle has no way for a plugin to add fields to the forum's grader, so this plugin adds the box with a small script
on the forum page, next to the grader's own form. The grader's own save, its unsaved-changes check and its
notifications are untouched. Because it depends on how the forum's grader is built, check it after each Moodle
upgrade: open *Grade users* in a forum with whole forum grading, write a comment, move to the next learner and back,
and check the learner's *View grades*.

## Requirements

Moodle 4.5 to 5.2.

## Licence

GNU GPL v3 or later.
