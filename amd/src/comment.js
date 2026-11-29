// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * An overall comment in whole forum grading.
 *
 * The forum's grader redraws its grade panel for each learner, so the comment box is added again each time, under the
 * panel's form (outside it, so the forum's own save and its unsaved-changes check are untouched). The box saves on its
 * own, a moment after the marker stops typing and when they leave it, into the learner's gradebook feedback. The
 * learner's View grades pop-up shows the comment under the grade.
 *
 * @module     local_forumoverallcomments/comment
 * @copyright  2026 Daniel Maloney
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Ajax from 'core/ajax';
import {getStrings} from 'core/str';

/** @var {Object} Where the forum's grader and View grades put things. */
const SELECTORS = {
    gradePanel: '[data-region="grading-panel-container"] [data-region="grade"]',
    currentUser: '[data-region="user_picker/user"] [data-region="name"][data-userid]',
    viewGradeButton: '[data-grade-action="view"]',
    viewGradeTemplate: '.modal [data-region="grade-template"]',
    box: '[data-region="local-forumoverallcomments"]',
    viewComment: '[data-region="local-forumoverallcomments-view"]',
};

/** @var {Number} Save this long after the marker stops typing (ms). */
const AUTOSAVE_DELAY = 1500;

let cmid = 0;
let strings = null;
let initialised = false;
let uniq = 0;
/** @var {Number} The learner whose View grades was opened last. */
let viewUserId = 0;

/**
 * The strings, fetched once.
 *
 * @return {Promise<Object>}
 */
const getText = async() => {
    if (!strings) {
        const keys = ['comment', 'commenthelp', 'loading', 'saving',
            'saved', 'notsaved', 'locked'];
        const values = await getStrings(keys.map(key => ({key, component: 'local_forumoverallcomments'})));
        strings = Object.fromEntries(keys.map((key, i) => [key, values[i]]));
    }
    return strings;
};

/**
 * Ask the server for a learner's comment.
 *
 * @param {Number} userid
 * @return {Promise<Object>}
 */
const fetchComment = (userid) => Ajax.call([{
    methodname: 'local_forumoverallcomments_get_comment',
    args: {cmid, userid},
}])[0];

/**
 * Save a learner's comment.
 *
 * @param {Number} userid
 * @param {String} text
 * @return {Promise<Object>}
 */
const saveComment = (userid, text) => Ajax.call([{
    methodname: 'local_forumoverallcomments_save_comment',
    args: {cmid, userid, text},
}])[0];

/**
 * Show a short status under the box.
 *
 * @param {HTMLElement} box
 * @param {String} message
 * @param {Boolean} [error=false]
 */
const setStatus = (box, message, error = false) => {
    const status = box.querySelector('[data-region="local-forumoverallcomments-status"]');
    status.textContent = message;
    status.classList.toggle('text-danger', error);
    status.classList.toggle('text-muted', !error);
};

/**
 * Save the box's text for the learner it was loaded for, if it changed.
 *
 * @param {HTMLElement} box
 */
const flush = async(box) => {
    clearTimeout(box.erTimer);
    const textarea = box.querySelector('textarea');
    const userid = Number(box.dataset.userid);
    const text = textarea.value;
    if (!userid || textarea.disabled || text === box.dataset.saved) {
        return;
    }
    // Marked as saved straight away, so leaving the box as it saves doesn't save twice.
    box.dataset.saved = text;
    const str = await getText();
    setStatus(box, str.saving);
    try {
        await saveComment(userid, text);
        if (Number(box.dataset.userid) === userid) {
            setStatus(box, str.saved);
        }
    } catch (error) {
        if (Number(box.dataset.userid) === userid) {
            // Not saved: let the next change try again.
            delete box.dataset.saved;
            setStatus(box, str.notsaved + ' ' + (error.message || ''), true);
        }
    }
};

/**
 * Fill the box with a learner's comment.
 *
 * @param {HTMLElement} box
 * @param {Number} userid
 */
const load = async(box, userid) => {
    const str = await getText();
    const textarea = box.querySelector('textarea');
    box.dataset.userid = String(userid);
    delete box.dataset.saved;
    textarea.disabled = true;
    textarea.value = '';
    setStatus(box, str.loading);
    try {
        const result = await fetchComment(userid);
        if (Number(box.dataset.userid) !== userid) {
            // The marker has moved on to another learner.
            return;
        }
        // Hidden rather than removed, so it isn't added straight back for this learner.
        box.hidden = !result.available || (!result.canedit && !result.locked);
        if (box.hidden) {
            return;
        }
        textarea.value = result.text;
        box.dataset.saved = result.text;
        textarea.disabled = !result.canedit;
        setStatus(box, result.locked ? str.locked : '');
    } catch (error) {
        if (Number(box.dataset.userid) === userid) {
            setStatus(box, str.notsaved + ' ' + (error.message || ''), true);
        }
    }
};

/**
 * Make the comment box.
 *
 * @return {Promise<HTMLElement>}
 */
const makeBox = async() => {
    const str = await getText();
    const id = 'local-forumoverallcomments-' + (++uniq);
    const box = document.createElement('div');
    box.className = 'local-forumoverallcomments pb-3';
    box.dataset.region = 'local-forumoverallcomments';

    const label = document.createElement('label');
    label.className = 'fw-bold mb-1';
    label.htmlFor = id;
    label.textContent = str.comment;

    const help = document.createElement('div');
    help.className = 'small text-muted mb-1';
    help.id = id + '-help';
    help.textContent = str.commenthelp;

    const textarea = document.createElement('textarea');
    textarea.className = 'form-control';
    textarea.id = id;
    textarea.rows = 6;
    textarea.disabled = true;
    textarea.setAttribute('aria-describedby', help.id);

    const status = document.createElement('div');
    status.className = 'small text-muted mt-1';
    status.dataset.region = 'local-forumoverallcomments-status';
    status.setAttribute('aria-live', 'polite');

    box.append(label, help, textarea, status);

    textarea.addEventListener('input', () => {
        clearTimeout(box.erTimer);
        box.erTimer = setTimeout(() => flush(box), AUTOSAVE_DELAY);
    });
    textarea.addEventListener('change', () => flush(box));
    textarea.addEventListener('blur', () => flush(box));
    return box;
};

/** @var {Boolean} A box is being made (makeBox waits for strings). */
let making = false;

/** @var {Number} How long a new grade panel waits for its learner's name before trusting the name shown (ms). */
const NAME_WAIT = 1500;

/**
 * Note a newly drawn grade panel, at once (before anything waits): the learner named on screen at this moment.
 *
 * When the marker moves to another learner, the grader draws the new learner's grade panel first and their name just
 * afterwards. So the name shown as a new panel appears is the previous learner's (or none, on opening), and their
 * comment must not appear, or be saved, in the new learner's panel. The box waits for the name to be drawn again.
 */
const notePanel = () => {
    const form = document.querySelector(SELECTORS.gradePanel + ' form');
    if (form && !form.erNoted) {
        form.erNoted = true;
        form.erStaleName = document.querySelector(SELECTORS.currentUser);
        form.erSince = Date.now();
        // In case the name was already the new learner's: look again once the wait is over.
        setTimeout(() => syncGrader(), NAME_WAIT + 100);
    }
};

/**
 * The grader: make sure the grade panel has the box, for the learner whose panel it is.
 */
const syncGrader = async() => {
    const panel = document.querySelector(SELECTORS.gradePanel);
    const form = panel ? panel.querySelector('form') : null;
    if (!form) {
        return;
    }
    notePanel();
    let box = panel.querySelector(SELECTORS.box);
    if (!box) {
        if (making) {
            return;
        }
        making = true;
        try {
            box = await makeBox();
        } finally {
            making = false;
        }
        if (!form.isConnected || panel.querySelector(SELECTORS.box)) {
            return;
        }
        panel.append(box);
        setStatus(box, (await getText()).loading);
    }
    const current = document.querySelector(SELECTORS.currentUser);
    if (!current || (current === form.erStaleName && Date.now() - form.erSince < NAME_WAIT)) {
        return;
    }
    const userid = Number(current.dataset.userid);
    if (Number(box.dataset.userid) !== userid) {
        load(box, userid);
    }
};

/**
 * View grades: show the comment under the grade.
 */
const syncView = async() => {
    const template = document.querySelector(SELECTORS.viewGradeTemplate);
    if (!template || !viewUserId) {
        return;
    }
    // Inside View grades' own block, under the grade, so it takes the same layout as the rows above.
    const container = template.closest('[data-region="view-grade"]') || template.parentElement;
    if (container.querySelector(SELECTORS.viewComment)) {
        return;
    }
    const block = document.createElement('div');
    block.className = 'px-3 pb-3';
    block.dataset.region = 'local-forumoverallcomments-view';
    block.hidden = true;
    container.append(block);
    try {
        const [result, str] = await Promise.all([fetchComment(viewUserId), getText()]);
        if (!result.html) {
            // Left empty (not removed), so it isn't asked for again.
            return;
        }
        const heading = document.createElement('h3');
        heading.className = 'fw-bold description w-100';
        heading.textContent = str.comment;
        const content = document.createElement('div');
        content.className = 'w-100';
        // Formatted and cleaned by the server, as the gradebook shows it.
        content.innerHTML = result.html;
        block.append(heading, content);
        block.hidden = false;
    } catch (error) {
        // Nothing shown: the rest of View grades is unaffected.
        return;
    }
};

/**
 * Start watching the forum page for the grader and View grades.
 *
 * @param {Number} forumcmid The forum's course module id
 */
export const init = (forumcmid) => {
    if (initialised) {
        return;
    }
    initialised = true;
    cmid = forumcmid;

    document.addEventListener('click', (e) => {
        const button = e.target.closest(SELECTORS.viewGradeButton);
        if (button) {
            viewUserId = Number(button.dataset.userid);
        }
    }, true);

    let queued = false;
    const observer = new MutationObserver(() => {
        // Straight away, while the name on screen is still the one shown when the panel changed.
        notePanel();
        if (queued) {
            return;
        }
        queued = true;
        requestAnimationFrame(() => {
            queued = false;
            syncGrader();
            syncView();
        });
    });
    observer.observe(document.body, {childList: true, subtree: true});
};
