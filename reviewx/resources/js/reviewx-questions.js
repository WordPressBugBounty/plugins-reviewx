/*
 * Questions & answers on the shop page.
 *
 * The HTML comes from the server (Qa\View): printed in the page when WordPress has a copy of the
 * questions, otherwise fetched here. That HTML is the same for everybody, because it may sit in a
 * page cache, so this script shows the controls that belong to the person looking (data-rvx-for).
 *
 * A guest who asked has no account. The answer to "is this my question?" is a token the cloud gave
 * their browser when they asked; it is kept in localStorage together with their votes.
 */
(function () {
    'use strict';

    var shared = window.rvxQuestions || {};
    var text = shared.text || {};
    var STORE_KEY = 'rvx_questions';
    var KEEP = 60 * 24 * 3600 * 1000; // what this browser remembers of its own questions and votes

    /* ---- what this browser remembers ---------------------------------------- */

    function recall() {
        var data = {};
        try { data = JSON.parse(localStorage.getItem(STORE_KEY) || '{}') || {}; } catch (e) { data = {}; }
        data.asked = data.asked || {};
        data.votes = data.votes || {};
        return data;
    }

    function remember(change) {
        var data = recall();
        change(data);
        var old = Date.now() - KEEP;
        Object.keys(data.asked).forEach(function (uid) { if (data.asked[uid].at < old) delete data.asked[uid]; });
        Object.keys(data.votes).forEach(function (uid) { if (data.votes[uid] < old) delete data.votes[uid]; });
        try { localStorage.setItem(STORE_KEY, JSON.stringify(data)); } catch (e) { /* private window: only for this page */ }
    }

    function tokenOf(uid) {
        var mine = recall().asked[uid];
        return mine ? mine.token : '';
    }

    /* ---- requests ------------------------------------------------------------ */

    var nonce = '';
    var noncePromise = null;

    // WordPress's own login cookie is not readable here; the plugin sets a marker next to it.
    function isMember() {
        try { return /(^|;\s*)(rvx_member|wordpress_logged_in_)=/.test(document.cookie) || document.body.classList.contains('logged-in'); } catch (e) { return false; }
    }

    // Never printed in the page: a cached page would carry an expired one.
    function getNonce(fresh) {
        if (!isMember()) return Promise.resolve('');
        if (nonce && !fresh) return Promise.resolve(nonce);
        if (!noncePromise) {
            noncePromise = fetch(shared.ajax + '?action=rest-nonce', { credentials: 'same-origin', cache: 'no-store' })
                .then(function (r) { return r.ok ? r.text() : ''; })
                .then(function (t) { nonce = /^[a-f0-9]{10}$/.test(t) ? t : ''; return nonce; })
                .catch(function () { return ''; })
                .then(function (t) { noncePromise = null; return t; });
        }
        return noncePromise;
    }

    function url(path, query) {
        var parts = [];
        Object.keys(query || {}).forEach(function (key) {
            var value = query[key];
            if (value !== undefined && value !== null && value !== '' && value !== false) {
                parts.push(encodeURIComponent(key) + '=' + encodeURIComponent(value === true ? 1 : value));
            }
        });
        // Plain permalinks: the address already has a query (?rest_route=…).
        var base = shared.api + path;
        return parts.length ? base + (base.indexOf('?') === -1 ? '?' : '&') + parts.join('&') : base;
    }

    function call(path, query, body, again) {
        if (shared.preview) return Promise.reject(new Error(shared.preview));
        return getNonce(again).then(function (n) {
            var headers = { Accept: 'application/json' };
            if (n) headers['X-WP-Nonce'] = n;
            if (body) headers['Content-Type'] = 'application/json';
            return fetch(url(path, query), {
                method: body ? 'POST' : 'GET',
                headers: headers,
                body: body ? JSON.stringify(body) : undefined,
                credentials: 'same-origin',
                cache: 'no-store',
            });
        }).then(function (response) {
            return response.json().catch(function () { return {}; }).then(function (json) {
                if (response.ok) return json;
                if (response.status === 403 && json.code === 'rest_cookie_invalid_nonce' && !again) return call(path, query, body, true);
                var error = new Error(json.message || text.error);
                error.reason = json.reason || '';
                error.status = response.status;
                error.data = json;
                throw error;
            });
        });
    }

    /* ---- who is looking ------------------------------------------------------- */

    var GUEST = { member: false, staff: false, answer: false };
    var sessions = {};

    function session(post) {
        if (!isMember()) return Promise.resolve(GUEST);
        if (!sessions[post]) {
            sessions[post] = call('/session', { post_id: post }).catch(function () { delete sessions[post]; return GUEST; });
        }
        return sessions[post];
    }

    /* ---- captcha --------------------------------------------------------------- */

    function loadGoogle(checks) {
        if (!checks.key || document.getElementById('reviewx-recaptcha-script')) return;
        var script = document.createElement('script');
        script.id = 'reviewx-recaptcha-script';
        script.async = true;
        if (checks.version === 'v2') {
            window.reviewxRecaptchaOnLoad = function () { document.dispatchEvent(new CustomEvent('rvx:recaptcha-ready')); };
            script.src = 'https://www.google.com/recaptcha/api.js?render=explicit&onload=reviewxRecaptchaOnLoad';
        } else {
            script.src = 'https://www.google.com/recaptcha/api.js?render=' + encodeURIComponent(checks.key);
        }
        document.head.appendChild(script);
    }

    /* Prepares the captcha of a form that was just opened. Nothing of Google is loaded before that. */
    function prepareCaptcha(form, checks) {
        if (checks.captcha === 'math') {
            var a = 1 + Math.floor(Math.random() * 9);
            var b = 1 + Math.floor(Math.random() * 9);
            form.rvxSum = a + b;
            var sum = part(form, 'sum');
            if (sum) sum.textContent = a + ' + ' + b + ' = ?';
            if (form.elements.sum) form.elements.sum.value = '';
            return;
        }
        if (checks.captcha !== 'google') return;
        loadGoogle(checks);
        var box = part(form, 'recaptcha');
        if (!box) return;
        var draw = function () {
            if (box.rvxWidget === undefined && window.grecaptcha && window.grecaptcha.render) {
                box.rvxWidget = window.grecaptcha.render(box, { sitekey: checks.key });
            }
        };
        if (window.grecaptcha && window.grecaptcha.render) {
            if (box.rvxWidget === undefined) draw(); else window.grecaptcha.reset(box.rvxWidget);
        } else {
            document.addEventListener('rvx:recaptcha-ready', draw, { once: true });
        }
    }

    function captchaToken(form, checks) {
        var g = window.grecaptcha;
        if (checks.captcha !== 'google') return Promise.resolve('');
        if (!g) return Promise.reject(new Error(text.recaptcha));
        if (checks.version === 'v2') {
            var box = part(form, 'recaptcha');
            var token = box && box.rvxWidget !== undefined ? g.getResponse(box.rvxWidget) : '';
            return token ? Promise.resolve(token) : Promise.reject(new Error(text.recaptcha));
        }
        return new Promise(function (resolve, reject) {
            g.ready(function () { g.execute(checks.key, { action: 'submit_review' }).then(resolve, function () { reject(new Error(text.recaptcha)); }); });
        });
    }

    /* ---- small helpers ---------------------------------------------------------- */

    function part(root, name) { return root.querySelector('[data-rvx-part="' + name + '"]'); }
    function all(root, selector) { return Array.prototype.slice.call(root.querySelectorAll(selector)); }
    function show(el, on) { if (el) el.hidden = !on; }
    function read(root, name) { try { return JSON.parse(root.getAttribute(name) || '{}'); } catch (e) { return {}; } }
    function fail(root, name, message) { var el = root.querySelector('[data-rvx-error="' + name + '"]'); if (el) el.textContent = message || ''; return !!el; }

    function debounce(fn, wait) {
        var timer;
        return function () { clearTimeout(timer); timer = setTimeout(fn, wait); };
    }

    /* Product tabs hide the section: open the tab before scrolling to something inside it. */
    function reveal(el) {
        var panel = el.closest('.woocommerce-Tabs-panel, [role="tabpanel"]');
        if (panel && panel.id && panel.offsetParent === null) {
            var link = document.querySelector('a[href="#' + panel.id + '"], [aria-controls="' + panel.id + '"]');
            if (link) link.click();
        }
        var accordion = el.closest('details:not([open])');
        if (accordion) accordion.open = true;
    }

    function scrollTo(el) {
        reveal(el);
        var calm = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        setTimeout(function () { el.scrollIntoView({ behavior: calm ? 'auto' : 'smooth', block: 'start' }); }, 60);
    }

    /* ---- one section -------------------------------------------------------------- */

    function start(root) {
        if (root.rvxStarted) return;
        root.rvxStarted = true;

        var config = read(root, 'data-rvx-questions');
        var checks = read(root, 'data-rvx-checks');
        var list = part(root, 'list');
        var state = { page: 1, pages: config.pages || 1, sort: config.sort, search: '', solved: false, seq: 0, who: GUEST, busy: false };

        /* -- list -- */

        function plain() { return !state.search && !state.solved && state.sort === 'activity'; }

        function query(page) {
            var q = { post_id: config.post, page: page, per_page: config.perPage, sort: state.sort, search: state.search, solved: state.solved, on: config.page };
            Object.keys(config.query || {}).forEach(function (key) { q[key] = config.query[key]; });
            if (config.mode === 'list') { delete q.post_id; q.list = 1; if (config.query && config.query.post_id) q.post_id = config.query.post_id; }
            return q;
        }

        function load(page) {
            if (!list) return Promise.resolve();
            var seq = ++state.seq;
            var more = page > 1;
            show(part(root, 'failed'), false);
            show(part(root, 'empty'), false);
            show(part(root, 'no-match'), false);
            show(part(root, 'loading'), !more);
            if (!more) { closeReply(); list.innerHTML = ''; show(part(root, 'more'), false); }
            list.setAttribute('aria-busy', 'true');

            return call('', query(page)).then(function (result) {
                if (seq !== state.seq) return;
                state.page = page;
                state.pages = result.pages;
                if (more) list.insertAdjacentHTML('beforeend', result.html); else list.innerHTML = result.html;
                var summary = part(root, 'summary');
                if (summary && !more && typeof result.summary === 'string') summary.innerHTML = result.summary;
                show(part(root, 'offline'), result.offline);
                finish(result.total);
                all(root, '[data-rvx-question]').forEach(dress);
                mine();
            }).catch(function () {
                if (seq !== state.seq) return;
                if (!more) finish(null);
                show(part(root, 'failed'), true);
            });
        }

        function finish(total) {
            list.removeAttribute('aria-busy');
            show(part(root, 'loading'), false);
            var none = total !== null && !list.children.length;
            show(part(root, 'empty'), none && plain());
            show(part(root, 'no-match'), none && !plain());
            show(part(root, 'more'), config.more && total !== null && state.page < state.pages);
            if (plain() && total !== null) show(part(root, 'tools'), total >= 3);
        }

        /* -- controls for the person looking -- */

        function isAsker(card) { return !!tokenOf(card.getAttribute('data-rvx-question')); }

        function dress(card) {
            var asker = isAsker(card);
            var may = {
                answer: state.who.staff || state.who.answer || config.answer === 'everyone',
                solve: state.who.staff || (asker && config.can.solve),
                best: state.who.staff || (asker && config.can.best),
            };
            may.talk = may.answer || asker;
            all(card, '[data-rvx-for]').forEach(function (el) {
                var rule = el.getAttribute('data-rvx-for');
                if (rule in may) el.hidden = !may[rule];
            });
            var votes = recall().votes;
            all(card, '[data-rvx-do="vote"]').forEach(function (button) {
                var uid = button.closest('[data-rvx-reply]').getAttribute('data-rvx-reply');
                button.setAttribute('aria-pressed', votes[uid] ? 'true' : 'false');
            });
        }

        function dressForm(form) {
            all(form, '[data-rvx-for="guest"]').forEach(function (el) { el.hidden = state.who.member; });
            all(form, '[data-rvx-for="shopper"]').forEach(function (el) { el.hidden = state.who.staff; });
            show(part(form, 'as-store'), state.who.staff);
        }

        /* -- the visitor's own questions that are not published yet -- */

        function mine() {
            var box = part(root, 'mine');
            var template = part(root, 'mine-template');
            if (!box || !template || config.mode !== 'section') return;
            var asked = recall().asked;
            box.innerHTML = '';
            Object.keys(asked).forEach(function (uid) {
                var question = asked[uid];
                if (question.post !== config.post) return;
                if (byUid(uid)) {
                    if (!question.live) remember(function (d) { if (d.asked[uid]) d.asked[uid].live = 1; });
                    return;
                }
                if (question.live) return;
                var card = template.content.firstElementChild.cloneNode(true);
                part(card, 'mine-body').textContent = question.body;
                box.appendChild(card);
                show(part(root, 'empty'), false);
                // Published by now, but further down the list? Looked up once an hour at most.
                if (Date.now() - (question.looked || 0) > 3600 * 1000 && Date.now() - question.at > 60 * 1000) {
                    remember(function (d) { if (d.asked[uid]) d.asked[uid].looked = Date.now(); });
                    thread(uid).then(function (html) { if (html) { remember(function (d) { if (d.asked[uid]) d.asked[uid].live = 1; }); card.remove(); insert(uid, html); } });
                }
            });
        }

        /* Accordion style: a question shows its answers only when open. */
        function fold(card, open) {
            if (!card) return;
            card.classList.toggle('rvx-qa__question--open', open);
            var button = card.querySelector('[data-rvx-do="toggle"]');
            if (button) button.setAttribute('aria-expanded', open ? 'true' : 'false');
        }

        /* Q & A style: the whole thread in place of the top answer. */
        function whole(card) {
            if (!card || !card.classList.contains('rvx-qa__item') || card.classList.contains('rvx-qa__question--all')) return;
            if (replyForm && card.contains(replyForm)) closeReply();
            card.classList.add('rvx-qa__question--all');
            var first = card.querySelector('.rvx-qa__all button, .rvx-qa__all a, [data-rvx-part="actions"] button:not([hidden])');
            if (first) first.focus({ preventScroll: true });
        }

        function byUid(uid) { return all(root, '[data-rvx-question]').filter(function (c) { return c.getAttribute('data-rvx-question') === uid; })[0] || null; }

        function thread(uid) {
            return call('/' + encodeURIComponent(uid), { list: config.mode === 'list' }).then(function (r) { return r.html; }).catch(function () { return ''; });
        }

        /* Puts a fresh copy of one question in the list, in place or on top. */
        function insert(uid, html) {
            var old = byUid(uid);
            var holder = document.createElement('div');
            holder.innerHTML = html;
            var card = holder.firstElementChild;
            if (!card) return null;
            if (old) {
                closeReply();
                fold(card, old.classList.contains('rvx-qa__question--open'));
                if (old.classList.contains('rvx-qa__question--all')) card.classList.add('rvx-qa__question--all');
                old.replaceWith(card);
            } else { list.insertBefore(card, list.firstChild); }
            show(part(root, 'empty'), false);
            dress(card);
            return card;
        }

        function refresh(uid) { return thread(uid).then(function (html) { return html ? insert(uid, html) : null; }); }

        /* -- ask -- */

        var askForm = part(root, 'ask-form');
        var askButton = root.querySelector('[data-rvx-do="ask-open"]');

        function openAsk() {
            show(part(root, 'ask'), true);
            show(part(root, 'thanks'), false);
            if (askButton) askButton.setAttribute('aria-expanded', 'true');
            return session(config.post).then(function (who) {
                state.who = who;
                var allowed = who.member || config.ask !== 'customers';
                show(part(root, 'login'), !allowed);
                show(askForm, allowed);
                if (!allowed) return;
                dressForm(askForm);
                prepareCaptcha(askForm, checks);
                if (config.mode !== 'form') askForm.elements.question.focus();
            });
        }

        function closeAsk() {
            show(part(root, 'ask'), false);
            if (askButton) { askButton.setAttribute('aria-expanded', 'false'); askButton.focus(); }
        }

        var similarSeq = 0;
        var similar = debounce(function () {
            var value = askForm.elements.question.value.trim();
            var seq = ++similarSeq;
            if (value.length < 10) { show(part(root, 'similar'), false); return; }
            call('/similar', { post_id: config.post, text: value }).then(function (result) {
                if (seq !== similarSeq) return;
                var ul = part(root, 'similar-list');
                ul.innerHTML = '';
                (result.questions || []).forEach(function (q) {
                    var li = document.createElement('li');
                    var button = document.createElement('button');
                    button.type = 'button';
                    button.className = 'rvx-text-start rvx-text-sm rvx-text-fg hover:rvx-underline';
                    button.setAttribute('data-rvx-do', 'similar');
                    button.setAttribute('data-uid', q.uid);
                    button.textContent = q.body;
                    li.appendChild(button);
                    ul.appendChild(li);
                });
                show(part(root, 'similar'), ul.children.length > 0);
            }).catch(function () { /* only a hint */ });
        }, 500);

        /* Validates, then sends. `fields` are the form's own ones. */
        function send(form, path, main, minimum, extra) {
            var f = form.elements;
            var guest = !state.who.member;
            var shopper = !state.who.staff;
            ['name', 'email', 'consent', 'captcha', 'form', main].forEach(function (name) { fail(form, name, ''); });

            var bad = null;
            function reject(field, message) { fail(form, field, message); bad = bad || field; }
            if (f[main].value.trim().length < minimum) reject(main, text[main]);
            if (guest && !f.name.value.trim()) reject('name', text.name);
            if (guest && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(f.email.value.trim())) reject('email', text.email);
            if (shopper && f.consent && !f.consent.checked) reject('consent', text.consent);
            if (shopper && checks.captcha === 'math' && parseInt(f.sum.value, 10) !== form.rvxSum) reject('captcha', text.captcha);
            if (bad) {
                var target = f[bad === 'captcha' ? 'sum' : bad];
                if (target && target.focus) target.focus();
                return Promise.resolve(null);
            }

            var submit = form.querySelector('[type="submit"]');
            if (state.busy) return Promise.resolve(null);
            state.busy = true;
            submit.disabled = true;

            return (shopper ? captchaToken(form, checks) : Promise.resolve('')).then(function (token) {
                var data = { name: guest ? f.name.value.trim() : '', email: guest ? f.email.value.trim() : '', website: f.website.value, consent: !!(f.consent && f.consent.checked), captcha: token };
                Object.keys(extra).forEach(function (key) { data[key] = extra[key]; });
                return call(path, null, data);
            }).catch(function (error) {
                if (!fail(form, error.reason === 'captcha_failed' ? 'captcha' : 'form', error.message || text.error)) fail(form, 'form', error.message || text.error);
                prepareCaptcha(form, checks);
                if (error.reason === 'duplicate' && error.data && error.data.uid) target(error.data.uid);
                return null;
            }).then(function (result) {
                state.busy = false;
                submit.disabled = false;
                return result;
            });
        }

        function ask() {
            var body = askForm.elements.question.value.trim();
            send(askForm, '', 'question', 10, { post_id: config.post, question: body, details: askForm.elements.details.value.trim() }).then(function (result) {
                if (!result) return;
                var published = result.status === 'published';
                remember(function (d) { d.asked[result.uid] = { token: result.token, post: config.post, body: body, at: Date.now(), live: published ? 1 : 0 }; });
                askForm.reset();
                count();
                show(part(root, 'similar'), false);
                if (config.mode === 'form') prepareCaptcha(askForm, checks); else show(part(root, 'ask'), false);
                if (askButton) askButton.setAttribute('aria-expanded', 'false');
                var thanks = part(root, 'thanks');
                thanks.textContent = result.message;
                show(thanks, true);
                thanks.focus();
                document.dispatchEvent(new CustomEvent('rvx:question-asked', { detail: { post: config.post, published: published } }));
            });
        }

        function count() { part(root, 'length').textContent = askForm.elements.question.value.length + '/500'; }

        /* -- reply -- */

        var replyForm = null;

        function closeReply() {
            if (replyForm) { replyForm.remove(); replyForm = null; }
        }

        function openReply(button) {
            var template = part(root, 'reply-template');
            var card = button.closest('[data-rvx-question]');
            var reply = button.closest('[data-rvx-reply]');
            closeReply();
            // Who is looking decides which fields the form has, so it opens once that is known.
            session(card.getAttribute('data-post')).then(function (who) {
                if (!button.isConnected) return;
                closeReply();
                state.who = who;
                replyForm = template.content.firstElementChild.cloneNode(true);
                replyForm.rvxCard = card;
                replyForm.rvxParent = reply ? reply.getAttribute('data-rvx-reply') : null;
                (reply || part(card, 'actions')).insertAdjacentElement(reply ? 'beforeend' : 'afterend', replyForm);
                dressForm(replyForm);
                prepareCaptcha(replyForm, checks);
                replyForm.elements.reply.focus();
            });
        }

        function reply() {
            var form = replyForm;
            var uid = form.rvxCard.getAttribute('data-rvx-question');
            send(form, '/' + encodeURIComponent(uid) + '/replies', 'reply', 2, { post_id: form.rvxCard.getAttribute('data-post'), reply: form.elements.reply.value.trim(), parent_uid: form.rvxParent, asker_token: tokenOf(uid) }).then(function (result) {
                if (!result) return;
                closeReply();
                var card = byUid(uid);
                if (result.status === 'published') {
                    if (form.rvxCard.classList.contains('rvx-qa__item')) form.rvxCard.classList.add('rvx-qa__question--all');
                    refresh(uid);
                } else if (card) {
                    var note = document.createElement('p');
                    note.className = 'rvx-mt-space8 rvx-text-sm rvx-text-success';
                    note.setAttribute('role', 'status');
                    note.textContent = result.message;
                    card.appendChild(note);
                }
            });
        }

        /* -- votes, solved, best answer -- */

        function vote(button) {
            var uid = button.closest('[data-rvx-reply]').getAttribute('data-rvx-reply');
            var helpful = button.getAttribute('aria-pressed') !== 'true';
            var card = button.closest('[data-rvx-question]');
            button.disabled = true;
            fail(card, 'card', '');
            call('/replies/' + encodeURIComponent(uid) + '/vote', null, { helpful: helpful }).then(function (result) {
                all(card, '[data-rvx-reply]').filter(function (r) { return r.getAttribute('data-rvx-reply') === uid; }).forEach(function (r) {
                    var b = r.querySelector('[data-rvx-do="vote"]');
                    if (!b || b.closest('[data-rvx-reply]') !== r) return;
                    b.setAttribute('aria-pressed', helpful ? 'true' : 'false');
                    part(b, 'votes').textContent = result.count || '';
                });
                remember(function (d) { if (helpful) d.votes[uid] = Date.now(); else delete d.votes[uid]; });
            }).catch(function (error) { fail(card, 'card', error.message); }).then(function () { button.disabled = false; });
        }

        function progress(button, action) {
            var card = button.closest('[data-rvx-question]');
            var uid = card.getAttribute('data-rvx-question');
            var answer = button.closest('[data-rvx-reply]');
            button.disabled = true;
            fail(card, 'card', '');
            // Picking the best answer also solves the question.
            if (action === 'best') action = card.getAttribute('data-progress') === 'solved' ? 'best_answer' : 'solve';
            call('/' + encodeURIComponent(uid) + '/progress', null, { action: action, reply_uid: answer ? answer.getAttribute('data-rvx-reply') : null, asker_token: tokenOf(uid) })
                .then(function () { return refresh(uid); })
                .catch(function (error) { fail(card, 'card', error.message); button.disabled = false; });
        }

        /* -- links to one question -- */

        function target(uid) {
            var found = byUid(uid);
            return (found ? Promise.resolve(found) : refresh(uid)).then(function (card) {
                if (!card) return;
                all(root, '.rvx-qa__question--target').forEach(function (c) { c.classList.remove('rvx-qa__question--target'); });
                card.classList.add('rvx-qa__question--target');
                fold(card, true);
                whole(card);
                scrollTo(card);
            });
        }

        function fromAddress() {
            var found = /^#rvx-question-([\w-]+)$/.exec(window.location.hash);
            if (!found || !list || config.mode !== 'section') return;
            // Shop tabs choose their first tab while the page loads; ours has to come after that.
            if (document.readyState !== 'complete') { window.addEventListener('load', function () { setTimeout(fromAddress, 0); }, { once: true }); return; }
            reveal(root);
            target(found[1]);
        }

        /* -- sort menu: our own list, not the browser's select -- */

        var sortMenu = part(root, 'sort-menu');
        function toggleSort(open) {
            if (!sortMenu) return;
            show(sortMenu, open);
            root.querySelector('[data-rvx-do="sort-toggle"]').setAttribute('aria-expanded', open ? 'true' : 'false');
            if (open) (sortMenu.querySelector('[aria-selected="true"]') || sortMenu.firstElementChild).focus();
        }
        function pickSort(option) {
            state.sort = option.getAttribute('data-value');
            all(sortMenu, '[role="option"]').forEach(function (o) { o.setAttribute('aria-selected', o === option ? 'true' : 'false'); });
            part(root, 'sort-label').textContent = option.textContent.trim();
            toggleSort(false);
            root.querySelector('[data-rvx-do="sort-toggle"]').focus();
            load(1);
        }

        /* -- events -- */

        root.addEventListener('click', function (event) {
            var el = event.target.closest('[data-rvx-do]');
            // Accordion style: the question text opens and closes it too.
            if (!el && root.classList.contains('rvx-qa--accordion') && event.target.closest('.rvx-qa__question-text') && !event.target.closest('a')) {
                el = event.target.closest('[data-rvx-question]').querySelector('[data-rvx-do="toggle"]');
            }
            if (!el || !root.contains(el)) return;
            switch (el.getAttribute('data-rvx-do')) {
                case 'ask-open': if (part(root, 'ask').hidden) openAsk(); else closeAsk(); break;
                case 'ask-close': closeAsk(); break;
                case 'similar': target(el.getAttribute('data-uid')); break;
                case 'sort-toggle': toggleSort(sortMenu.hidden); break;
                case 'sort': pickSort(el); break;
                case 'more': el.disabled = true; load(state.page + 1).then(function () { el.disabled = false; }); break;
                case 'retry': load(1); break;
                case 'thread': el.disabled = true; refresh(el.closest('[data-rvx-question]').getAttribute('data-rvx-question')).then(function (card) { if (!card) el.disabled = false; }); break;
                case 'reply': openReply(el); break;
                case 'reply-close': closeReply(); break;
                case 'vote': vote(el); break;
                case 'solve': progress(el, 'solve'); break;
                case 'reopen': progress(el, 'reopen'); break;
                case 'best': progress(el, 'best'); break;
                case 'toggle': fold(el.closest('[data-rvx-question]'), !el.closest('[data-rvx-question]').classList.contains('rvx-qa__question--open')); break;
                case 'all': whole(el.closest('[data-rvx-question]')); break;
            }
        });

        root.addEventListener('submit', function (event) {
            event.preventDefault();
            if (event.target === askForm) ask(); else if (event.target === replyForm) reply();
        });

        root.addEventListener('keydown', function (event) {
            var option = event.target.closest('[role="option"]');
            if (event.key === 'Escape') {
                if (sortMenu && !sortMenu.hidden) { toggleSort(false); root.querySelector('[data-rvx-do="sort-toggle"]').focus(); }
                return;
            }
            if (!option) return;
            var next = { ArrowDown: option.nextElementSibling, ArrowUp: option.previousElementSibling, Home: sortMenu.firstElementChild, End: sortMenu.lastElementChild }[event.key];
            if (next) { event.preventDefault(); next.focus(); }
            if (event.key === 'Enter' || event.key === ' ') { event.preventDefault(); pickSort(option); }
            if (event.key === 'Tab') toggleSort(false);
        });

        document.addEventListener('click', function (event) {
            var box = part(root, 'sort');
            if (box && !sortMenu.hidden && !box.contains(event.target)) toggleSort(false);
        });

        var search = part(root, 'search');
        if (search) {
            search.addEventListener('input', debounce(function () {
                var value = search.value.trim();
                if (value !== state.search) { state.search = value; load(1); }
            }, 400));
            part(root, 'solved').addEventListener('change', function () { state.solved = this.checked; load(1); });
        }

        if (askForm) {
            askForm.elements.question.addEventListener('input', function () { count(); if (config.mode === 'section') similar(); });
            document.addEventListener('rvx:question-asked', function (event) {
                if (event.detail.post !== config.post || !list) return;
                if (event.detail.published) load(1); else mine();
            });
        }

        /* -- first paint -- */

        if (list) {
            if (config.load) {
                load(1).then(fromAddress);
            } else {
                all(root, '[data-rvx-question]').forEach(dress);
                mine();
                fromAddress();
            }
            window.addEventListener('hashchange', fromAddress);
        }
        if (config.mode === 'form') {
            openAsk();
        } else if (isMember() && config.post) {
            // Members may be allowed to answer; asked once the section is (nearly) on screen.
            var known = function () { session(config.post).then(function (who) { state.who = who; all(root, '[data-rvx-question]').forEach(dress); }); };
            if ('IntersectionObserver' in window) {
                var watcher = new IntersectionObserver(function (entries) {
                    if (entries.some(function (e) { return e.isIntersecting; })) { watcher.disconnect(); known(); }
                }, { rootMargin: '300px' });
                watcher.observe(root);
            } else {
                known();
            }
        }
    }

    /* ---- [rvx-question-count] on a page that had no numbers when it was built ------- */

    function counts() {
        var waiting = all(document, '[data-rvx-question-count]');
        if (!waiting.length) return;
        var ids = waiting.map(function (el) { return el.getAttribute('data-rvx-question-count'); });
        call('/count', { post_ids: ids.filter(function (id, i) { return ids.indexOf(id) === i; }).slice(0, 100).join(','), on: waiting[0].getAttribute('data-page') }).then(function (result) {
            waiting.forEach(function (el) {
                var label = result.labels[el.getAttribute('data-rvx-question-count')];
                if (label) { el.textContent = label; el.removeAttribute('data-rvx-question-count'); }
            });
        }).catch(function () { /* the number is simply not shown */ });
    }

    function boot() {
        all(document, '[data-rvx-questions]').forEach(start);
        counts();
        // Sections that arrive later: pop-ups, page builders, AJAX product pages.
        if (window.MutationObserver) {
            new MutationObserver(debounce(function () { all(document, '[data-rvx-questions]').forEach(start); }, 100))
                .observe(document.body, { childList: true, subtree: true });
        }
    }

    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot); else boot();
})();
