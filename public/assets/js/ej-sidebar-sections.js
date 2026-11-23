/*
 * Filament sidebar centers (AdminPanelProvider::CENTERS): Customer Center, Supplier Center, ...
 *
 * Filament has one level of navigation groups. The classic sidebar has one more above them: the center
 * headers, QuickBooks style. Every group of a center is rendered with data-ej-section /
 * data-ej-section-label and a data-ej-folded bound to this store (AdminPanelProvider::navigationGroup());
 * this file adds a heading, with the center's icon (the <template id="ej-center-icons"> of
 * resources/views/filament/sidebar-search.blade.php), above the first group of each center and keeps
 * track of which center is open.
 *
 * Behaviour copies the classic sidebar (resources/views/layouts/app.blade.php):
 *   - the centers are an accordion: opening one folds the one that was open;
 *   - on load the center holding the page being shown opens, otherwise the one left open last time,
 *     and on a first visit the first center;
 *   - the choice is kept in localStorage under the classic sidebar's key, so both UIs agree. The key
 *     of the old sections ('ej-sidebar-section') is removed: its values name sections that are gone;
 *   - "Collapse all" (the button beside the menu search, collapseAll()) folds every center and every
 *     group; Filament's own store keeps the groups folded, and the classic sidebar's
 *     'ej-sidebar-all-folded' flag keeps the center of the page being shown and its group shut on the
 *     next pages too, until a center or a group is opened again.
 *
 * A heading is only added for a center that has a group on the page: Filament leaves out a group
 * whose items the role may not open, so a heading never stands on its own.
 *
 * The icon rail (collapsed desktop sidebar) shows every group icon; the headings shrink to dividers.
 * In the expanded sidebar the open center's groups sit in one rounded panel, Quickbook style: the
 * first and last group of each center are tagged ej-panel-first / ej-panel-last (markPanels()).
 *
 * Loaded in the <head> so the store is registered on alpine:init. The headings are not part of
 * Filament's markup, so a Livewire re-render of the sidebar drops them; an observer puts them back.
 */
(function () {
    'use strict';

    var STORE = 'ej-sidebar-center';

    try {
        window.localStorage.removeItem('ej-sidebar-section');  // the sections before the centers
    } catch (e) {
        // storage switched off
    }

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

    /** "Collapse all" was the last word: nothing opens by itself on the next page (see the header). */
    var FOLDED = 'ej-sidebar-all-folded';

    function allFolded() {
        try {
            return window.localStorage.getItem(FOLDED) === '1';
        } catch (e) {
            return false;
        }
    }

    function setAllFolded(on) {
        try {
            if (on) {
                window.localStorage.setItem(FOLDED, '1');
            } else {
                window.localStorage.removeItem(FOLDED);
            }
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

    /** A copy of the center's icon, or null when the page has none for it. */
    function iconOf(key) {
        var icons = document.getElementById('ej-center-icons');
        var icon = icons && icons.content ? icons.content.querySelector('[data-ej-center-icon="' + key + '"]') : null;

        return icon ? icon.cloneNode(true) : null;
    }

    function heading(key, label) {
        var li = document.createElement('li');
        var button = document.createElement('button');
        var text = document.createElement('span');
        var icon = iconOf(key);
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

        if (icon) {
            button.appendChild(icon);
        }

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

        if (allFolded()) {
            key = '';                                       // "Collapse all"
        } else if (active) {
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

        if (!ul || !sidebar || typeof sidebar.groupIsCollapsed !== 'function' || allFolded()) {
            return;
        }

        groupsOf(ul).forEach(function (group) {
            var label = group.getAttribute('data-group-label');

            if (group.classList.contains('fi-active') && label && sidebar.groupIsCollapsed(label)) {
                sidebar.toggleCollapsedGroup(label);
            }
        });
    }

    /* ---------------------------------------------------------------------------------------------
     * Menu search (resources/views/filament/sidebar-search.blade.php).
     *
     * While there is a query every center counts as open, every group shows its items, and
     * whatever does not match is hidden with .ej-nav-hidden: a link matches when each word of the
     * query is found in its center, group or own label, so "sales return" or "vat" both work.
     * Classes rather than inline styles, so Alpine's own x-show on the same elements is left alone;
     * the flag that unfolds collapsed groups sits on <html>, outside the Livewire sidebar, so a
     * re-render cannot drop it.
     * ------------------------------------------------------------------------------------------ */

    function normalise(text) {
        return String(text || '').toLowerCase().replace(/&/g, ' and ').replace(/\s+/g, ' ').trim();
    }

    function itemsOf(group) {
        return group.querySelectorAll(':scope > .fi-sidebar-group-items > .fi-sidebar-item');
    }

    function labelOf(item) {
        var label = item.querySelector('.fi-sidebar-item-label');

        return label ? label.textContent : '';
    }

    /** Hides what does not match the query and returns how many links are left. */
    function applyFilter(query) {
        var ul = list();
        var terms = normalise(query).split(' ').filter(Boolean);
        var filtering = terms.length > 0;
        var matches = 0;
        var sectionHits = {};

        document.documentElement.toggleAttribute('data-ej-nav-filtering', filtering);

        if (!ul) {
            return 0;
        }

        Array.prototype.forEach.call(ul.children, function (group) {
            if (!group.classList.contains('fi-sidebar-group')) {
                return;
            }

            var context = (group.getAttribute('data-ej-section-label') || '') + ' ' + (group.getAttribute('data-group-label') || '');
            var hits = 0;

            Array.prototype.forEach.call(itemsOf(group), function (item) {
                var text = normalise(context + ' ' + labelOf(item));
                var hit = !filtering || terms.every(function (term) { return text.indexOf(term) !== -1; });

                item.classList.toggle('ej-nav-hidden', !hit);

                if (hit) {
                    hits++;
                }
            });

            group.classList.toggle('ej-nav-hidden', filtering && hits === 0);

            var section = group.getAttribute('data-ej-section');

            if (section) {
                sectionHits[section] = (sectionHits[section] || 0) + hits;
            }

            matches += hits;
        });

        Array.prototype.forEach.call(ul.querySelectorAll(':scope > .ej-nav-section'), function (h) {
            h.classList.toggle('ej-nav-hidden', filtering && !sectionHits[h.getAttribute('data-ej-section-heading')]);
        });

        markPanels(ul);

        return matches;
    }

    /**
     * The open center's groups are drawn as one rounded panel (ej-filament-layout.css), but they are
     * sibling <li>s of the nav list: tag the first and the last group of each center that the search
     * left on screen, so the panel gets its top and bottom edges. Called from applyFilter(), which
     * also runs after every Livewire re-render of the sidebar (see observe()), so the tags come back.
     */
    function markPanels(ul) {
        var shown = {};

        groupsOf(ul).forEach(function (group) {
            group.classList.remove('ej-panel-first', 'ej-panel-last');

            if (group.classList.contains('ej-nav-hidden')) {
                return;
            }

            var key = group.getAttribute('data-ej-section');

            (shown[key] = shown[key] || []).push(group);
        });

        Object.keys(shown).forEach(function (key) {
            shown[key][0].classList.add('ej-panel-first');
            shown[key][shown[key].length - 1].classList.add('ej-panel-last');
        });
    }

    /** The links the search left on screen, in sidebar order. */
    function visibleLinks() {
        var ul = list();

        if (!ul) {
            return [];
        }

        return Array.prototype.filter.call(
            ul.querySelectorAll('.fi-sidebar-group-items > .fi-sidebar-item > a[href]'),
            function (a) { return a.offsetParent !== null; },
        );
    }

    function searchInput() {
        return document.getElementById('ej-nav-search-input');
    }

    // "/" anywhere outside a field jumps to the menu search, as on GitHub or YouTube.
    document.addEventListener('keydown', function (event) {
        if (event.key !== '/' || event.ctrlKey || event.metaKey || event.altKey || event.defaultPrevented) {
            return;
        }

        var target = event.target;

        if (target && (target.isContentEditable || /^(input|textarea|select)$/i.test(target.tagName))) {
            return;
        }

        if (!window.Alpine || !window.Alpine.store('ejNavSections') || !searchInput()) {
            return;
        }

        event.preventDefault();
        window.Alpine.store('ejNavSections').focusSearch();
    });

    // Down / up arrows walk through the results; up from the first one goes back to the field.
    document.addEventListener('keydown', function (event) {
        if ((event.key !== 'ArrowDown' && event.key !== 'ArrowUp') || !document.documentElement.hasAttribute('data-ej-nav-filtering')) {
            return;
        }

        var links = visibleLinks();
        var at = links.indexOf(document.activeElement);

        if (at === -1) {
            return;
        }

        event.preventDefault();

        if (event.key === 'ArrowDown') {
            (links[at + 1] || links[at]).focus();
        } else if (at === 0) {
            searchInput().focus();
        } else {
            links[at - 1].focus();
        }
    });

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

                var store = window.Alpine && window.Alpine.store('ejNavSections');

                if (store) {
                    store.matches = applyFilter(store.query);  // a re-render brings back hidden links
                }
            });
        }).observe(sidebar, { childList: true, subtree: true });
    }

    document.addEventListener('alpine:init', function () {
        window.Alpine.store('ejNavSections', {
            open: '',

            /** The menu search query and how many links it leaves (sidebar-search.blade.php). */
            query: '',
            matches: 0,

            init: function () {
                var store = this;
                var start = function () {
                    ensureHeadings();
                    store.open = initialSection();
                    observe();
                    window.Alpine.effect(function () {
                        store.matches = applyFilter(store.query);
                    });
                };

                // Alpine normally starts after the body is parsed; wait for it if not.
                if (list()) {
                    start();
                } else {
                    document.addEventListener('DOMContentLoaded', start);
                }
            },

            /** While searching every section is open; what does not match is hidden instead. */
            isOpen: function (key) {
                return this.query.trim() !== '' || this.open === key;
            },

            toggle: function (key) {
                if (this.query.trim() !== '') {
                    return;  // the headings only show where the results are while searching
                }

                this.open = this.open === key ? '' : key;
                remember(this.open);

                if (this.open !== '') {
                    setAllFolded(false);
                }
            },

            /**
             * The "Collapse all" button: every collapsible group is folded through Filament's own
             * store (collapseGroup(), persisted under its 'collapsedGroups' key), the open center is
             * folded and remembered as such, and the flag keeps the page's own center and group
             * shut on the next pages. A menu search counts every group as open, so it is cleared.
             */
            collapseAll: function () {
                var sidebar = window.Alpine.store('sidebar');

                this.query = '';
                setAllFolded(true);

                if (sidebar && typeof sidebar.collapseGroup === 'function') {
                    Array.prototype.forEach.call(
                        document.querySelectorAll('#fi-main-sidebar .fi-sidebar-group.fi-collapsible[data-group-label]'),
                        function (group) {
                            sidebar.collapseGroup(group.getAttribute('data-group-label'));
                        },
                    );
                }

                this.open = '';
                remember('');
            },

            /** Enter in the search field: open the first link left. */
            openFirst: function () {
                var first = visibleLinks()[0];

                if (this.query.trim() !== '' && first) {
                    first.click();
                }
            },

            /** Down arrow in the search field: into the results. */
            focusFirst: function () {
                var first = visibleLinks()[0];

                if (this.query.trim() !== '' && first) {
                    first.focus();
                }
            },

            /** "/" or the rail button: expand the sidebar if it is the icon rail, then focus the field. */
            focusSearch: function () {
                var sidebar = window.Alpine.store('sidebar');

                if (sidebar && !sidebar.isOpen) {
                    sidebar.open();
                }

                window.setTimeout(function () {
                    var input = searchInput();

                    if (input) {
                        input.focus();
                        input.select();
                    }
                }, 50);
            },
        });
    });

    // While searching, every group counts as unfolded, so the matches inside a folded group show.
    // Filament's own groupIsCollapsed() is wrapped rather than its stored state changed (nothing is
    // written to its localStorage). An item list cannot be forced open with CSS: Tailwind's base
    // layer hides [hidden] with !important, and a layered !important beats any unlayered rule.
    // Wrapped on alpine:initializing, after every store is registered but before the tree is
    // initialised, so every x-show that reads it also depends on the query.
    document.addEventListener('alpine:initializing', function () {
        var sidebar = window.Alpine.store('sidebar');

        if (!sidebar || typeof sidebar.groupIsCollapsed !== 'function') {
            return;
        }

        var groupIsCollapsed = sidebar.groupIsCollapsed;
        var toggleCollapsedGroup = sidebar.toggleCollapsedGroup;

        // Unfolding a group by hand ends "Collapse all" (see the header).
        sidebar.toggleCollapsedGroup = function (label) {
            if (groupIsCollapsed.call(this, label)) {
                setAllFolded(false);
            }

            return toggleCollapsedGroup.call(this, label);
        };

        sidebar.groupIsCollapsed = function (label) {
            var sections = window.Alpine.store('ejNavSections');

            if (sections && sections.query.trim() !== '') {
                return false;
            }

            return groupIsCollapsed.call(this, label);
        };
    });

    // Filament's own store exists only once Alpine has started.
    document.addEventListener('alpine:initialized', openActiveGroup);
})();
