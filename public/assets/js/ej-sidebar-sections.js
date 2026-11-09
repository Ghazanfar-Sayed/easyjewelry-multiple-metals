/*
 * Filament sidebar sections (AdminPanelProvider::SECTIONS).
 *
 * Filament has one level of navigation groups. The classic sidebar has one more above them: section
 * headers (Sales, Purchasing, Inventory, ...). Every group of a section is rendered with
 * data-ej-section / data-ej-section-label and an x-show bound to this store
 * (AdminPanelProvider::navigationGroup()); this file adds a heading above the first group of each
 * section and keeps track of which section is open.
 *
 * Behaviour copies the classic sidebar (resources/views/layouts/app.blade.php):
 *   - the sections are an accordion: opening one folds the one that was open;
 *   - on load the section holding the page being shown opens, otherwise the one left open last time,
 *     and on a first visit the first section;
 *   - the choice is kept in localStorage under the classic sidebar's key, so both UIs agree.
 *
 * A heading is only added for a section that has a group on the page: Filament leaves out a group
 * whose items the role may not open, so a heading never stands on its own.
 *
 * The icon rail (collapsed desktop sidebar) shows every group icon; the headings shrink to dividers.
 *
 * Loaded in the <head> so the store is registered on alpine:init. The headings are not part of
 * Filament's markup, so a Livewire re-render of the sidebar drops them; an observer puts them back.
 */
(function () {
    'use strict';

    var STORE = 'ej-sidebar-section';

    function read() {
        try {
            return window.localStorage.getItem(STORE);
        } catch (e) {
            return null;  // storage switched off: the sidebar simply forgets between pages
        }
    }

    function remember(key) {
        try {
            window.localStorage.setItem(STORE, key);
        } catch (e) {
            // see read()
        }
    }

    function list() {
        return document.querySelector('#fi-main-sidebar .fi-sidebar-nav-groups');
    }

    function groupsOf(ul) {
        return Array.prototype.filter.call(ul.children, function (el) {
            return el.classList.contains('fi-sidebar-group') && el.hasAttribute('data-ej-section');
        });
    }

    /** Section keys that have at least one group on the page, in sidebar order. */
    function sectionKeys(ul) {
        var keys = [];

        groupsOf(ul).forEach(function (group) {
            var key = group.getAttribute('data-ej-section');

            if (keys.indexOf(key) === -1) {
                keys.push(key);
            }
        });

        return keys;
    }

    function heading(key, label) {
        var li = document.createElement('li');
        var button = document.createElement('button');
        var text = document.createElement('span');
        var chevron = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
        var path = document.createElementNS('http://www.w3.org/2000/svg', 'path');
        var isOpen = "$store.ejNavSections.isOpen('" + key + "')";

        li.className = 'ej-nav-section';
        li.setAttribute('data-ej-section-heading', key);
        li.setAttribute('x-data', '');
        li.setAttribute('x-bind:class', "{ 'ej-open': " + isOpen + ' }');

        button.type = 'button';
        button.className = 'ej-nav-section-btn';
        button.setAttribute('x-bind:aria-expanded', isOpen + " ? 'true' : 'false'");
        button.setAttribute('x-bind:tabindex', '$store.sidebar.isOpen ? 0 : -1');
        button.setAttribute('x-on:click', "$store.ejNavSections.toggle('" + key + "')");

        text.className = 'ej-nav-section-label';
        text.textContent = label;

        chevron.setAttribute('viewBox', '0 0 20 20');
        chevron.setAttribute('fill', 'currentColor');
        chevron.setAttribute('aria-hidden', 'true');
        chevron.setAttribute('class', 'ej-nav-section-chevron');
        path.setAttribute('fill-rule', 'evenodd');
        path.setAttribute('d', 'M5.22 8.22a.75.75 0 0 1 1.06 0L10 11.94l3.72-3.72a.75.75 0 1 1 1.06 1.06l-4.25 4.25a.75.75 0 0 1-1.06 0L5.22 9.28a.75.75 0 0 1 0-1.06Z');
        path.setAttribute('clip-rule', 'evenodd');
        chevron.appendChild(path);

        button.appendChild(text);
        button.appendChild(chevron);
        li.appendChild(button);

        return li;
    }

    /** One heading right above the first group of each section on the page; idempotent. */
    function ensureHeadings() {
        var ul = list();

        if (!ul) {
            return;
        }

        var wanted = {};

        groupsOf(ul).forEach(function (group) {
            var key = group.getAttribute('data-ej-section');
            var prev = group.previousElementSibling;

            while (prev && prev.classList.contains('ej-nav-section')) {
                prev = prev.previousElementSibling;
            }

            if (!prev || prev.getAttribute('data-ej-section') !== key) {
                wanted[key] = group;  // the first group of its section
            }
        });

        // drop a heading that is no longer right above the first group of its section
        Array.prototype.forEach.call(ul.querySelectorAll(':scope > .ej-nav-section'), function (h) {
            var key = h.getAttribute('data-ej-section-heading');

            if (wanted[key] && h.nextElementSibling === wanted[key]) {
                delete wanted[key];
            } else {
                h.remove();
            }
        });

        Object.keys(wanted).forEach(function (key) {
            var group = wanted[key];

            ul.insertBefore(heading(key, group.getAttribute('data-ej-section-label') || key), group);
        });
    }

    /** The section to open on load (see the header comment), remembered for the next page. */
    function initialSection() {
        var ul = list();

        if (!ul) {
            return '';
        }

        var keys = sectionKeys(ul);
        var active = groupsOf(ul).filter(function (g) { return g.classList.contains('fi-active'); })[0];
        var remembered = read();
        var key;

        if (active) {
            key = active.getAttribute('data-ej-section');   // the page being shown
        } else if (remembered === '') {
            key = '';                                       // all folded on purpose
        } else if (remembered && keys.indexOf(remembered) !== -1) {
            key = remembered;
        } else {
            key = keys[0] || '';                            // first visit, or a section this role cannot see
        }

        remember(key);

        return key;
    }

    /** The group holding the page being shown is unfolded, as in the classic sidebar. */
    function openActiveGroup() {
        var ul = list();
        var sidebar = window.Alpine.store('sidebar');

        if (!ul || !sidebar || typeof sidebar.groupIsCollapsed !== 'function') {
            return;
        }

        groupsOf(ul).forEach(function (group) {
            var label = group.getAttribute('data-group-label');

            if (group.classList.contains('fi-active') && label && sidebar.groupIsCollapsed(label)) {
                sidebar.toggleCollapsedGroup(label);
            }
        });
    }

    var observing = false;

    function observe() {
        var sidebar = document.getElementById('fi-main-sidebar');

        if (observing || !sidebar || typeof MutationObserver === 'undefined') {
            return;
        }

        observing = true;

        var queued = false;

        new MutationObserver(function () {
            if (queued) {
                return;
            }

            queued = true;
            window.requestAnimationFrame(function () {
                queued = false;
                ensureHeadings();
            });
        }).observe(sidebar, { childList: true, subtree: true });
    }

    document.addEventListener('alpine:init', function () {
        window.Alpine.store('ejNavSections', {
            open: '',

            init: function () {
                var store = this;
                var start = function () {
                    ensureHeadings();
                    store.open = initialSection();
                    observe();
                };

                // Alpine normally starts after the body is parsed; wait for it if not.
                if (list()) {
                    start();
                } else {
                    document.addEventListener('DOMContentLoaded', start);
                }
            },

            isOpen: function (key) {
                return this.open === key;
            },

            toggle: function (key) {
                this.open = this.open === key ? '' : key;
                remember(this.open);
            },
        });
    });

    // Filament's own store exists only once Alpine has started.
    document.addEventListener('alpine:initialized', openActiveGroup);
})();
