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
 * Script of the course view in the Moodle App.
 *
 * Answers of the brain refresh are kept on the device until the server has them, so a round also works without a network.
 *
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/* eslint-disable no-undef, no-invalid-this */

const component = this;
const site = component.CoreSitesProvider.getCurrentSite();
const store = 'format_atlas_reviews_' + site.getId();

// The app has already decoded the data.
component.view = component.CONTENT_OTHERDATA.view;
component.index = 0;
component.isOpen = false;
component.waiting = false;

const read = () => {
    try {
        return JSON.parse(localStorage.getItem(store)) || [];
    } catch (error) {
        return [];
    }
};

const write = (list) => {
    localStorage.setItem(store, JSON.stringify(list));
    component.waiting = list.length > 0;
};

// Questions that were answered without a network are not asked again.
const known = read().map((entry) => entry.id);
component.view.cards = component.view.cards.filter((card) => !known.includes(card.id));

let sending = false;
const send = async() => {
    if (sending) {
        return;
    }
    sending = true;
    let list = read();
    const courses = [];
    while (list.length) {
        const entry = list[0];
        try {
            await site.write('format_atlas_review_card', {courseid: entry.courseid, id: entry.id, rating: entry.rating});
            courses.push(entry.courseid);
        } catch (error) {
            // Without an error code there was no answer: try again later. A refusal by the server is final.
            if (!error || !error.errorcode) {
                break;
            }
        }
        list = read().slice(1);
        write(list);
    }
    if (!list.length && courses.length) {
        const courseid = courses[courses.length - 1];
        await site.write('format_atlas_finish_refresh', {courseid}).catch(() => null);
    }
    sending = false;
    component.waiting = read().length > 0;
    // The app does not notice changes after an await by itself.
    if (component.ChangeDetectorRef) {
        component.ChangeDetectorRef.detectChanges();
    }
};

component.card = () => component.view.cards[component.index];

component.position = () => Math.min(component.index + 1, component.view.cards.length) + ' / ' + component.view.cards.length;

component.reveal = () => {
    component.isOpen = true;
};

component.rate = (rating) => {
    const list = read();
    list.push({courseid: component.view.courseid, id: component.card().id, rating: rating});
    write(list);
    component.index++;
    component.isOpen = false;
    if (!component.card()) {
        send();
    }
};

component.modules = (section) => section.contents ? section.contents.filter((item) => item.modname) : section.modules || [];

component.changed = () => {
    if (component.completionChanged && component.completionChanged.emit) {
        component.completionChanged.emit();
    }
};

if (known.length) {
    send();
}
