/*!
 * Nusantara Fleet — interaksi global ringan (tanpa dependensi).
 * - Bilah progres navigasi + status loading tombol saat form dikirim (umpan balik instan)
 * - Prefetch halaman saat kursor diarahkan ke tautan (navigasi terasa instan)
 * - Modal (Esc / klik latar untuk menutup), dropdown, tab, filter & pencarian tabel
 */
(function () {
    'use strict';

    var doc = document;

    function closestEl(target, selector) {
        return target instanceof Element ? target.closest(selector) : null;
    }

    /* ------------------------------------------------------------ */
    /* 1. Navigation progress bar                                    */
    /* ------------------------------------------------------------ */
    var bar = doc.createElement('div');
    bar.className = 'nav-progress';
    var barTimer = null;

    function startProgress() {
        if (!bar.isConnected) doc.body.appendChild(bar);
        clearInterval(barTimer);
        var width = 8;
        bar.style.transition = 'none';
        bar.style.width = '0';
        void bar.offsetWidth;
        bar.style.transition = '';
        bar.classList.add('is-active');
        bar.style.width = width + '%';
        barTimer = setInterval(function () {
            width += (90 - width) * 0.08;
            bar.style.width = width + '%';
        }, 180);
    }

    function stopProgress() {
        clearInterval(barTimer);
        if (!bar.isConnected) return;
        bar.style.width = '100%';
        setTimeout(function () {
            bar.classList.remove('is-active');
            bar.style.width = '0';
        }, 250);
    }

    function isPlainLeftClick(e) {
        return e.button === 0 && !e.metaKey && !e.ctrlKey && !e.shiftKey && !e.altKey;
    }

    function isNavigableLink(a) {
        if (!a || !a.href || a.target === '_blank' || a.hasAttribute('download')) return false;
        if (a.dataset.noProgress !== undefined) return false;
        var url;
        try { url = new URL(a.href, location.href); } catch (err) { return false; }
        if (url.origin !== location.origin) return false;
        if (url.pathname === location.pathname && url.search === location.search && url.hash) return false;
        return true;
    }

    doc.addEventListener('click', function (e) {
        var a = closestEl(e.target, 'a');
        if (a && isPlainLeftClick(e) && !e.defaultPrevented && isNavigableLink(a)) startProgress();
    });

    /* ------------------------------------------------------------ */
    /* 2. Form submit: loading state + anti double submit            */
    /* ------------------------------------------------------------ */
    doc.addEventListener('submit', function (e) {
        var form = e.target;
        if (e.defaultPrevented || !(form instanceof HTMLFormElement)) return;
        if (form.target === '_blank' || form.method.toLowerCase() === 'dialog') return;
        if (form.dataset.submitting === '1') { e.preventDefault(); return; }
        form.dataset.submitting = '1';

        var btn = e.submitter || form.querySelector('button[type="submit"], button:not([type])');
        if (btn && btn.dataset.noLoading === undefined) {
            btn.style.minWidth = btn.offsetWidth + 'px';
            btn.classList.add('is-loading');
            btn.setAttribute('aria-busy', 'true');
        }
        // Tidak menonaktifkan tombol secara langsung agar name/value submitter tetap terkirim
        setTimeout(function () {
            form.querySelectorAll('button[type="submit"], button:not([type]), input[type="submit"]').forEach(function (b) {
                b.disabled = true;
            });
        }, 0);
        startProgress();
    }, false);

    // Pulihkan status saat pengguna kembali via tombol Back (bfcache)
    window.addEventListener('pageshow', function () {
        stopProgress();
        doc.querySelectorAll('form[data-submitting="1"]').forEach(function (f) {
            delete f.dataset.submitting;
            f.querySelectorAll('button, input[type="submit"]').forEach(function (b) {
                b.disabled = false;
                b.classList.remove('is-loading');
                b.removeAttribute('aria-busy');
                b.style.minWidth = '';
            });
        });
    });

    /* ------------------------------------------------------------ */
    /* 3. Hover prefetch (instant navigation)                         */
    /* ------------------------------------------------------------ */
    var prefetched = new Set();
    var hoverTimer = null;
    var canPrefetch = (function () {
        var l = doc.createElement('link');
        return !!(l.relList && l.relList.supports && l.relList.supports('prefetch'));
    })();
    var conn = navigator.connection;
    var saveData = conn && (conn.saveData || /2g/.test(conn.effectiveType || ''));

    function prefetch(a) {
        if (!canPrefetch || saveData || !isNavigableLink(a) || a.dataset.noPrefetch !== undefined) return;
        var url = new URL(a.href, location.href);
        url.hash = '';
        var key = url.href;
        if (prefetched.has(key) || key === location.href.split('#')[0]) return;
        prefetched.add(key);
        var link = doc.createElement('link');
        link.rel = 'prefetch';
        link.href = key;
        link.as = 'document';
        doc.head.appendChild(link);
    }

    doc.addEventListener('mouseover', function (e) {
        var a = closestEl(e.target, 'a[href]');
        if (!a) return;
        clearTimeout(hoverTimer);
        hoverTimer = setTimeout(function () { prefetch(a); }, 80);
    }, { passive: true });
    doc.addEventListener('mouseout', function () { clearTimeout(hoverTimer); }, { passive: true });
    doc.addEventListener('touchstart', function (e) {
        var a = closestEl(e.target, 'a[href]');
        if (a) prefetch(a);
    }, { passive: true });

    /* ------------------------------------------------------------ */
    /* 4. Modal                                                       */
    /* ------------------------------------------------------------ */
    var lastFocus = null;
    var modalBackdropMouseDown = null;

    function openModal(id) {
        var m = doc.getElementById(id);
        if (!m) return;
        lastFocus = doc.activeElement;
        m.classList.add('is-open');
        m.setAttribute('aria-hidden', 'false');
        doc.body.classList.add('modal-open');
        var first = m.querySelector('[autofocus], textarea, input:not([type="hidden"]), select');
        if (first) setTimeout(function () { first.focus(); if (first.select && first.type === 'number') first.select(); }, 60);
    }

    function closeModal(id) {
        var m = typeof id === 'string' ? doc.getElementById(id) : id;
        if (!m) return;
        m.classList.remove('is-open');
        m.setAttribute('aria-hidden', 'true');
        if (!doc.querySelector('.modal.is-open')) doc.body.classList.remove('modal-open');
        if (lastFocus && lastFocus.focus) lastFocus.focus();
    }

    doc.addEventListener('mousedown', function (e) {
        modalBackdropMouseDown = (e.target instanceof Element && e.target.classList.contains('modal')) ? e.target : null;
    });

    doc.addEventListener('click', function (e) {
        var opener = closestEl(e.target, '[data-modal-open]');
        if (opener) { e.preventDefault(); openModal(opener.dataset.modalOpen); return; }
        var closer = closestEl(e.target, '[data-modal-close]');
        if (closer) { e.preventDefault(); closeModal(closer.closest('.modal')); return; }
        if (e.target instanceof Element && e.target.classList.contains('modal') && modalBackdropMouseDown === e.target) {
            closeModal(e.target);
        }
        modalBackdropMouseDown = null;
    });

    /* ------------------------------------------------------------ */
    /* 5. Dropdown                                                    */
    /* ------------------------------------------------------------ */
    function setDropdownClosed(dropdown) {
        dropdown.classList.remove('is-open');
        var btn = dropdown.querySelector('[data-dropdown-toggle]');
        if (btn) btn.setAttribute('aria-expanded', 'false');
    }

    doc.addEventListener('click', function (e) {
        var toggle = closestEl(e.target, '[data-dropdown-toggle]');
        var openOnes = doc.querySelectorAll('.dropdown.is-open');
        if (toggle) {
            var dd = toggle.closest('.dropdown');
            var wasOpen = dd.classList.contains('is-open');
            openOnes.forEach(setDropdownClosed);
            if (!wasOpen) {
                dd.classList.add('is-open');
                toggle.setAttribute('aria-expanded', 'true');
            }
            return;
        }
        openOnes.forEach(function (d) {
            if (!d.contains(e.target)) setDropdownClosed(d);
        });
    });

    doc.addEventListener('keydown', function (e) {
        if (e.key !== 'Escape') return;
        var m = doc.querySelector('.modal.is-open');
        if (m) { closeModal(m); return; }
        doc.querySelectorAll('.dropdown.is-open').forEach(setDropdownClosed);
    });

    /* ------------------------------------------------------------ */
    /* 6. Tabs (state disimpan di URL hash agar tetap setelah redirect) */
    /* ------------------------------------------------------------ */
    function syncTabInputs(group, name) {
        doc.querySelectorAll('[data-tab-sync="' + group + '"]').forEach(function (input) {
            if (name === 'bookings') {
                input.disabled = true;
                input.value = '';
            } else {
                input.disabled = false;
                input.value = name;
            }
        });
        doc.querySelectorAll('[data-active-tab-input="' + group + '"]').forEach(function (input) {
            input.value = name;
        });
    }

    function activateTab(group, name, updateHash) {
        var tabs = doc.querySelectorAll('[data-tab-group="' + group + '"] [data-tab]');
        var found = false;
        tabs.forEach(function (t) {
            var active = t.dataset.tab === name;
            if (active) found = true;
            t.classList.toggle('is-active', active);
            t.setAttribute('aria-selected', String(active));
        });
        if (!found) return false;
        doc.querySelectorAll('[data-tab-panel-group="' + group + '"]').forEach(function (p) {
            p.hidden = p.dataset.tabPanel !== name;
        });
        syncTabInputs(group, name);
        if (updateHash) {
            try {
                var url = new URL(location.href);
                url.searchParams.delete('tab');
                url.hash = '#' + name;
                history.replaceState(null, '', url.pathname + url.search + url.hash);
            } catch (err) {
                history.replaceState(null, '', '#' + name);
            }
        }
        doc.dispatchEvent(new CustomEvent('tab:shown', { detail: { group: group, name: name } }));
        return true;
    }

    doc.addEventListener('click', function (e) {
        var t = closestEl(e.target, '[data-tab]');
        if (!t) return;
        var group = t.closest('[data-tab-group]');
        if (!group) return;
        e.preventDefault();
        activateTab(group.dataset.tabGroup, t.dataset.tab, true);
    });

    function restoreTabsFromHash() {
        var hash = location.hash.replace('#', '');
        if (hash) {
            var matched = false;
            doc.querySelectorAll('[data-tab-group]').forEach(function (g) {
                if (activateTab(g.dataset.tabGroup, hash, false)) matched = true;
            });
            if (matched) return;
        }
        var tabParam = new URLSearchParams(location.search).get('tab');
        if (tabParam) {
            doc.querySelectorAll('[data-tab-group]').forEach(function (g) {
                activateTab(g.dataset.tabGroup, tabParam, false);
            });
        }
    }

    /* ------------------------------------------------------------ */
    /* 7. Table filter (segmented) + instant search                   */
    /* ------------------------------------------------------------ */
    function applyTableFilters(tableId) {
        var table = doc.getElementById(tableId);
        if (!table) return;
        var rows = table.querySelectorAll('tbody tr[data-status], tbody tr[data-row]');
        var empty = table.querySelector('[data-filter-empty]');
        if (rows.length === 0) {
            if (empty) empty.hidden = true;
            return;
        }
        var seg = doc.querySelector('[data-filter-table="' + tableId + '"] button.is-active');
        var allowed = seg && seg.dataset.filter !== 'all' ? seg.dataset.filter.split(',') : null;
        var search = doc.querySelector('[data-search-table="' + tableId + '"]');
        var q = search ? search.value.trim().toLowerCase() : '';
        var visible = 0;
        rows.forEach(function (row) {
            var okStatus = !allowed || allowed.indexOf(row.dataset.status) !== -1;
            var okSearch = !q || row.textContent.toLowerCase().indexOf(q) !== -1;
            var show = okStatus && okSearch;
            row.hidden = !show;
            if (show) visible++;
        });
        if (empty) empty.hidden = visible !== 0;
    }

    doc.addEventListener('click', function (e) {
        var b = closestEl(e.target, '[data-filter-table] button[data-filter]');
        if (!b) return;
        var seg = b.closest('[data-filter-table]');
        seg.querySelectorAll('button').forEach(function (x) { x.classList.toggle('is-active', x === b); });
        applyTableFilters(seg.dataset.filterTable);
    });

    var searchTimer = null;
    doc.addEventListener('input', function (e) {
        var s = closestEl(e.target, '[data-search-table]');
        if (!s) return;
        clearTimeout(searchTimer);
        searchTimer = setTimeout(function () { applyTableFilters(s.dataset.searchTable); }, 60);
    });

    /* ------------------------------------------------------------ */
    /* 8. Collapsible panels & flash auto-dismiss                     */
    /* ------------------------------------------------------------ */
    doc.addEventListener('click', function (e) {
        var head = closestEl(e.target, '[data-collapse-toggle]');
        if (head && !closestEl(e.target, 'button, a, form')) {
            var panel = head.closest('[data-collapsible]');
            if (panel) {
                panel.classList.toggle('is-collapsed');
                if (panel.id) {
                    try { localStorage.setItem('collapse:' + panel.id, panel.classList.contains('is-collapsed') ? '1' : '0'); } catch (err) {}
                }
            }
        }
        var close = closestEl(e.target, '[data-dismiss]');
        if (close) dismiss(close.closest('.alert'));
    });

    function dismiss(el) {
        if (!el) return;
        el.classList.add('fade-out');
        setTimeout(function () { el.remove(); }, 300);
    }

    /* ------------------------------------------------------------ */
    /* 9. Lazy script loader (mis. Chart.js hanya saat tab analitik dibuka) */
    /* ------------------------------------------------------------ */
    var scriptCache = {};
    function loadScript(src) {
        if (!scriptCache[src]) {
            scriptCache[src] = new Promise(function (resolve, reject) {
                var s = doc.createElement('script');
                s.src = src; s.async = true;
                s.onload = resolve; s.onerror = reject;
                doc.head.appendChild(s);
            });
        }
        return scriptCache[src];
    }

    /* ------------------------------------------------------------ */
    /* 10. Init                                                       */
    /* ------------------------------------------------------------ */
    function init() {
        restoreTabsFromHash();
        doc.querySelectorAll('[data-collapsible]').forEach(function (p) {
            try { if (localStorage.getItem('collapse:' + p.id) === '1') p.classList.add('is-collapsed'); } catch (err) {}
        });
        doc.querySelectorAll('.alert[data-autodismiss]').forEach(function (el) {
            setTimeout(function () { dismiss(el); }, parseInt(el.dataset.autodismiss, 10) || 6000);
        });
    }

    if (doc.readyState === 'loading') doc.addEventListener('DOMContentLoaded', init); else init();

    window.NF = {
        openModal: openModal,
        closeModal: closeModal,
        activateTab: activateTab,
        loadScript: loadScript,
        applyTableFilters: applyTableFilters,
        startProgress: startProgress,
        stopProgress: stopProgress
    };
})();
