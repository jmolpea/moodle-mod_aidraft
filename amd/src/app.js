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
 * The attempt of a participant: confirming sections, explaining decisions, and reviewing the draft.
 *
 * @module     mod_aidraft/app
 * @copyright  2026 Inter-American Development Bank (IDB)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Ajax from 'core/ajax';
import Notification from 'core/notification';
import Templates from 'core/templates';
import {getString} from 'core/str';

/** @var {HTMLElement} Element the attempt is rendered in. */
let root = null;

/** @var {HTMLElement} Region that announces changes to screen readers. */
let live = null;

/** @var {number} Id of the attempt. */
let attemptid = 0;

/** @var {string} Phase of the attempt on screen. */
let phase = '';

/** @var {boolean} Whether a request to the server is in flight. */
let busy = false;

/**
 * Calls a web service of the activity.
 *
 * @param {string} name Name of the function, without the component.
 * @param {Object} args Arguments besides the attempt id.
 * @returns {Promise<Object>}
 */
const call = (name, args = {}) => Ajax.call([{
    methodname: 'mod_aidraft_' + name,
    args: {attemptid, ...args},
}])[0];

/**
 * Finds an element of the attempt by its region.
 *
 * @param {string} name Name of the region.
 * @returns {HTMLElement|null}
 */
const region = (name) => root.querySelector(`[data-region="${name}"]`);

/**
 * Tells screen readers what has just happened.
 *
 * @param {string} text Message.
 */
const announce = (text) => {
    live.textContent = '';
    if (text) {
        // The region is emptied first so the same message is read again when it repeats.
        window.setTimeout(() => {
            live.textContent = text;
        }, 100);
    }
};

/**
 * Enables or disables every control while a request is in flight.
 *
 * @param {boolean} state Whether a request is in flight.
 */
const setBusy = (state) => {
    busy = state;
    root.querySelectorAll('button, textarea').forEach((control) => {
        control.disabled = state;
    });
    root.setAttribute('aria-busy', state ? 'true' : 'false');
};

/**
 * The message for screen readers after the screen changes.
 *
 * @param {Object} state State returned by the server.
 * @param {boolean} changed Whether the phase is new.
 * @returns {Promise<string>}
 */
const messageFor = async(state, changed) => {
    if (state.haserror) {
        return state.error;
    }
    if (state.isworking) {
        return state.workingtext;
    }
    if (!changed && !state.isreview) {
        return '';
    }
    const keys = {
        confirm: 'live_confirm',
        decisions: 'live_questions',
        review: 'live_draftready',
        accepted: 'live_accepted',
    };
    return keys[state.phase] ? getString(keys[state.phase], 'mod_aidraft') : '';
};

/**
 * Shows the state of the attempt.
 *
 * @param {Object} state State returned by the server.
 * @returns {Promise<void>}
 */
const show = async(state) => {
    const changed = state.phase !== phase;
    if (state.isupload || (state.isaccepted && changed)) {
        // Uploading uses a Moodle form, which the page renders. Accepting changes
        // the completion shown in the header of the activity, which is also the page's.
        window.location.reload();
        return;
    }
    phase = state.phase;
    const {html, js} = await Templates.renderForPromise('mod_aidraft/app', state);
    await Templates.replaceNodeContents(root, html, js);
    busy = false;
    root.setAttribute('aria-busy', 'false');
    announce(await messageFor(state, changed));
    if (changed) {
        const heading = region('step-heading');
        if (heading) {
            heading.focus();
        }
    }
};

/**
 * Asks the server for the work the AI owes, one piece at a time, until the
 * draft or the questions are ready or a call fails.
 *
 * @returns {Promise<void>}
 */
const work = async() => {
    let state = null;
    do {
        busy = true;
        state = await call('generate');
        await show(state);
    } while (state.isworking && !state.haserror);
};

/**
 * Sends an action, shows the result and lets the AI work when it is its turn.
 *
 * @param {string} name Name of the web service.
 * @param {Object} args Arguments besides the attempt id.
 * @returns {Promise<void>}
 */
const act = async(name, args = {}) => {
    if (busy) {
        return;
    }
    setBusy(true);
    try {
        const state = await call(name, args);
        await show(state);
        if (state.isworking && !state.haserror) {
            await work();
        }
    } catch (error) {
        setBusy(false);
        Notification.exception(error);
    }
};

/**
 * Asks for confirmation before an action that closes or discards something.
 *
 * @param {string} key Prefix of the strings: key_title, key_question and key_yes.
 * @returns {Promise<boolean>} Whether the participant confirmed.
 */
const confirmed = async(key) => {
    const [title, question, yes] = await Promise.all([
        getString(key + '_title', 'mod_aidraft'),
        getString(key + '_question', 'mod_aidraft'),
        getString(key + '_yes', 'mod_aidraft'),
    ]);
    return Notification.saveCancelPromise(title, question, yes).then(() => true).catch(() => false);
};

/**
 * Sends the explanations of the participant.
 *
 * @param {HTMLFormElement} form Form of the explanations.
 */
const sendExplanations = (form) => {
    const explanations = [];
    let empty = null;
    form.querySelectorAll('textarea[data-number]').forEach((textarea) => {
        const text = textarea.value.trim();
        if (text === '' && empty === null) {
            empty = textarea;
        }
        explanations.push({number: parseInt(textarea.dataset.number, 10), text});
    });
    const error = region('explanations-error');
    error.hidden = empty === null;
    if (empty !== null) {
        empty.focus();
        return;
    }
    act('submit_explanations', {explanations});
};

/**
 * Sends a change request.
 */
const sendChange = () => {
    const textarea = region('change-text');
    const request = textarea.value.trim();
    const error = region('change-error');
    error.hidden = request !== '';
    if (request === '') {
        textarea.focus();
        return;
    }
    region('changing').hidden = false;
    getString('change_working', 'mod_aidraft').then(announce).catch(Notification.exception);
    act('request_change', {request});
};

/**
 * Shows the differences between an earlier version and the one on screen.
 *
 * @param {number} from Number of the earlier version.
 * @returns {Promise<void>}
 */
const compare = async(from) => {
    const to = parseInt(root.querySelector('[data-current="true"]').dataset.version, 10);
    try {
        const comparison = await Ajax.call([{
            methodname: 'mod_aidraft_compare_versions',
            args: {attemptid, from: Math.min(from, to), to: Math.max(from, to)},
        }])[0];
        const {html, js} = await Templates.renderForPromise('mod_aidraft/compare', comparison);
        const target = region('comparison');
        await Templates.replaceNodeContents(target, html, js);
        target.querySelector('[data-region="compare-heading"]').focus();
    } catch (error) {
        Notification.exception(error);
    }
};

/**
 * Handles the buttons of the attempt.
 *
 * @param {Event} event Click.
 */
const onClick = async(event) => {
    const button = event.target.closest('[data-action]');
    if (!button || !root.contains(button) || busy) {
        return;
    }
    switch (button.dataset.action) {
        case 'confirm':
            act('confirm_sections');
            break;
        case 'reupload':
            act('back_to_upload');
            break;
        case 'retry':
            setBusy(true);
            work().catch((error) => {
                setBusy(false);
                Notification.exception(error);
            });
            break;
        case 'accept':
            if (await confirmed('accept')) {
                act('accept_draft');
            }
            break;
        case 'reject':
            if (await confirmed('reject')) {
                act('back_to_upload');
            }
            break;
        case 'restore':
            act('restore_version', {version: parseInt(button.dataset.version, 10)});
            break;
        case 'compare':
            compare(parseInt(button.dataset.version, 10));
            break;
        case 'close-compare':
            region('comparison').replaceChildren();
            break;
        default:
            break;
    }
};

/**
 * Handles the forms of the attempt.
 *
 * @param {Event} event Submit.
 */
const onSubmit = (event) => {
    const form = event.target.closest('form[data-region]');
    if (!form || !root.contains(form)) {
        return;
    }
    event.preventDefault();
    if (busy) {
        return;
    }
    if (form.dataset.region === 'explanations') {
        sendExplanations(form);
    } else if (form.dataset.region === 'change') {
        sendChange();
    }
};

/**
 * Starts the script on the page of an attempt.
 *
 * @param {number} id Id of the attempt.
 * @param {string} currentphase Phase the page was rendered in.
 * @param {boolean} working Whether the AI owes something right now.
 */
export const init = (id, currentphase, working) => {
    root = document.querySelector('[data-region="aidraft-root"]');
    live = document.querySelector('[data-region="aidraft-live"]');
    if (!root || !live) {
        return;
    }
    attemptid = id;
    phase = currentphase;
    root.addEventListener('click', onClick);
    root.addEventListener('submit', onSubmit);
    if (working) {
        work().catch((error) => {
            setBusy(false);
            Notification.exception(error);
        });
    }
};
