/*
 * ReviewX storefront state (Alpine).
 *
 * One `rvxStorefront($el)` instance per root element. The root carries its
 * configuration in `data-rvx-config` (JSON written by Twig):
 *
 *   {
 *     mode: 'widget' | 'product' | 'all' | 'ids' | 'stats' | 'my-account',
 *     product: { id, postType, postTitle },
 *     userInfo: { isLoggedIn, id, name, email, isVerified },
 *     domain: { baseRestUrl },
 *     formLevelData: { … form labels … },
 *     canReview: bool,                    // server-side eligibility (StorefrontSubmissionGuard)
 *     show: { graph, filter, list, form, per_page } // shortcode toggles
 *     params: { post_type, sort_by, rating, attachment, per_page } // [rvx-review-list]
 *     ids: [ … ],                         // [rvx-reviews]
 *     i18n: { key: translated string }
 *   }
 *
 * Settings, aggregation and the review list load in parallel where they can;
 * `status` / `listStatus` drive skeleton, error and ready rendering. Every
 * request goes through the site's own REST proxy (/wp-json/reviewx/api/v1/storefront).
 */
(function () {
    const DEFAULT_LABELS = {
        write_a_review: 'Write a review',
        text_rating_star_title: 'Rating',
        text_review_title: 'Review title',
        placeholder_review_title: 'Sum it up in a few words',
        text_review_description: 'Review',
        placeholder_review_description: 'What did you like or dislike?',
        text_full_name: 'Name',
        placeholder_full_name: 'Your name',
        text_email_name: 'Email',
        placeholder_email_name: 'you@example.com',
        text_attachment_title: 'Photos / videos',
        placeholder_upload_photo: 'Add photo or video',
        text_mark_as_anonymous: 'Post anonymously',
        text_recommended_title: 'Would you recommend it?',
    };

    const MAX_FILES = 5;
    const MAX_FILE_MB = 10;

    // Several roots on one page (widget + shortcodes) share settings/insight
    // responses instead of each fetching their own.
    const shared = new Map();
    function sharedFetch(key, loader) {
        if (!shared.has(key)) {
            shared.set(key, loader().catch((e) => { shared.delete(key); throw e; }));
        }
        return shared.get(key);
    }

    // REST nonce for members, fetched at runtime instead of being baked into the
    // (possibly page-cached) markup. Shared by every root on the page.
    const session = {
        nonce: '',
        promise: null,
        // WordPress's auth cookies are httpOnly; the plugin sets a readable marker
        // next to them. A page rendered for a member (not from a guest cache) is
        // trusted too, so users logged in before the marker existed still work.
        hasLoginCookie(config) {
            if (config?.userInfo?.isLoggedIn) return true;
            try { return /(^|;\s*)(rvx_member|wordpress_logged_in_)=/.test(document.cookie); } catch (e) { return false; }
        },
        read() {
            try {
                const c = JSON.parse(sessionStorage.getItem('rvx_session') || 'null');
                if (c && c.nonce && Date.now() - c.ts < 10 * 60 * 1000) return c.nonce;
            } catch (e) { /* storage unavailable */ }
            return '';
        },
        write(nonce) {
            try { sessionStorage.setItem('rvx_session', JSON.stringify({ nonce, ts: Date.now() })); } catch (e) { /* ignore */ }
        },
        async nonceFor(config, force = false) {
            if (!this.hasLoginCookie(config)) return '';
            if (!force) {
                if (this.nonce) return this.nonce;
                const cached = this.read();
                if (cached) { this.nonce = cached; return cached; }
            }
            if (!this.promise) {
                const ajaxUrl = config.domain?.ajaxUrl || '/wp-admin/admin-ajax.php';
                this.promise = fetch(`${ajaxUrl}?action=rest-nonce`, { credentials: 'same-origin', cache: 'no-store' })
                    .then((r) => (r.ok ? r.text() : ''))
                    .then((t) => { this.nonce = /^[a-f0-9]{10}$/.test(t) ? t : ''; if (this.nonce) this.write(this.nonce); return this.nonce; })
                    .catch(() => '')
                    .finally(() => { this.promise = null; });
            }
            return this.promise;
        },
    };

    function freshForm(user) {
        return {
            rating: 0,
            criterias: {},
            title: '',
            feedback: '',
            reviewer_name: user?.name || '',
            reviewer_email: user?.email || '',
            is_recommended: 'true',
            is_anonymous: false,
            consent: false,
            honeypot: '',
        };
    }

    function rvxStorefront(el) {
        let config = {};
        try { config = JSON.parse(el?.dataset?.rvxConfig || '{}'); } catch (e) { config = {}; }

        return {
            config,
            mode: config.mode || 'widget',
            product: config.product || { id: null, postType: 'product' },
            user: config.userInfo || { isLoggedIn: false },
            canReview: !!config.canReview,
            labels: { ...DEFAULT_LABELS, ...(config.formLevelData || {}) },
            i18n: config.i18n || {},
            baseRestUrl: `${config.domain?.baseRestUrl || ''}/api/v1/storefront`,

            /* ---- server data ------------------------------------------------ */
            settings: null,        // { review_settings, widget_settings, security_settings }
            aggregation: null,     // insight.aggregation
            criteriaStats: {},
            productInfo: null,     // insight.product
            reviews: [],
            meta: {},
            status: 'loading',     // loading | ready | error   (settings + aggregation)
            listStatus: 'loading', // loading | ready | error   (review list)
            loadingMore: false,
            listSeq: 0,

            /* ---- filters ---------------------------------------------------- */
            filter: { rating: 'all', attachment: 'both', sort: 'newest_first' },
            appliedFilter: { rating: 'all', attachment: 'both' },
            openMenu: null,        // 'filter' | 'sort' | null

            /* ---- form ------------------------------------------------------- */
            form: freshForm(config.userInfo),
            hoverRating: 0,
            hoverCriteria: {},
            errors: {},
            submitting: false,
            submitError: '',
            files: [],             // [{ file, url, kind }]
            fileError: '',
            dragging: false,
            mathCaptcha: { a: 0, b: 0, answer: '' },
            recaptchaToken: null,
            myAccountOrder: null,

            /* ---- overlays --------------------------------------------------- */
            detail: { open: false, review: null, attachment: null },
            successOpen: false,
            shareFor: null,        // '<scope>:<wp_unique_id>' of the review whose share menu is open
            shareDirection: {},    // per review: 'up' | 'down'
            toast: { show: false, message: '', kind: 'info' },
            toastTimer: null,

            /* ================================================================ */
            get reviewSettings() { return this.settings?.review_settings?.reviews || {}; },
            get widgetSettings() { return this.settings?.widget_settings || {}; },
            get securitySettings() { return this.settings?.security_settings || {}; },
            get layout() { return this.widgetSettings?.outline?.layout_type || 'grid'; },
            get multicriteria() { return this.reviewSettings?.multicriteria || {}; },
            get criterias() { return (this.multicriteria.enable && Array.isArray(this.multicriteria.criterias)) ? this.multicriteria.criterias : []; },
            get likes() { return this.reviewSettings?.enable_likes_dislikes || { enabled: false, options: {} }; },
            // The admin setting is a single choice saved as two flags: "Allow only like" →
            // allow_likes, "Allow like & dislike" → allow_dislikes (with allow_likes false).
            // So allow_dislikes means BOTH buttons, as it did in 2.5.x — reading it as
            // "dislike only" hid the like button in that mode.
            get showLikes() { return !!(this.likes.enabled && (this.likes.options?.allow_likes || this.likes.options?.allow_dislikes)); },
            get showDislikes() { return !!(this.likes.enabled && this.likes.options?.allow_dislikes); },
            get showShare() { return !!this.reviewSettings.allow_review_sharing; },
            get filterOptions() { return this.widgetSettings?.filter_and_sort_options || { filter_options: {}, sort_options: {} }; },
            get canFilterRating() { return !!this.filterOptions.filter_options?.by_rating && this.config.show?.rating !== 'off'; },
            get canFilterMedia() { return !!this.filterOptions.filter_options?.by_media && this.config.show?.attachment !== 'off'; },
            get canSortRating() { return !!this.filterOptions.sort_options?.by_rating && this.config.show?.sort_by !== 'off'; },
            get canSortTime() { return !!this.filterOptions.sort_options?.by_time && this.config.show?.sort_by !== 'off'; },
            get showFilterMenu() { return this.config.forceFilters ? true : (this.canFilterRating || this.canFilterMedia); },
            get showSortMenu() { return this.config.forceFilters ? true : (this.canSortRating || this.canSortTime); },
            get showFilterBar() { return (this.config.show?.filter ?? 'on') !== 'off' && (this.showFilterMenu || this.showSortMenu || this.canReview); },
            get activeFilterCount() { return (this.appliedFilter.rating !== 'all' ? 1 : 0) + (this.appliedFilter.attachment !== 'both' ? 1 : 0); },
            get hasReviews() { return this.reviews.length > 0; },
            get showProduct() { return ['all', 'ids'].includes(this.mode) && (this.config.show?.product ?? 'on') !== 'off'; },
            get isFiltering() { return this.activeFilterCount > 0 || this.filter.sort !== 'newest_first'; },
            get mediaAllowed() { return !!(this.reviewSettings.photo_reviews_allowed || this.reviewSettings.video_reviews_allowed); },
            get acceptTypes() {
                const p = this.reviewSettings.photo_reviews_allowed;
                const v = this.reviewSettings.video_reviews_allowed;
                return [p ? 'image/*' : null, v ? 'video/*' : null].filter(Boolean).join(',');
            },
            get uploadLabel() {
                const p = this.reviewSettings.photo_reviews_allowed;
                const v = this.reviewSettings.video_reviews_allowed;
                if (p && v) return this.t('upload_photo_video', 'Add photos or videos');
                if (v) return this.t('upload_video', 'Add videos');
                return this.t('upload_photo', 'Add photos');
            },
            get recaptcha() { return this.reviewSettings?.recaptcha || { enabled: false }; },
            get recaptchaType() { return this.recaptcha.enabled ? (this.recaptcha.type || 'math') : null; },
            get recaptchaVersion() { return this.securitySettings?.google_recaptcha?.version || 'v3'; },
            get recaptchaSiteKey() { return this.securitySettings?.google_recaptcha?.site_key || ''; },
            get averageRating() { return Number(this.aggregation?.total_avg_review) || 0; },
            get totalReviews() { return Number(this.aggregation?.total_reviews) || 0; },
            get showBadge() { return !!this.widgetSettings?.display_badges && this.averageRating >= 4; },
            get distribution() {
                const a = this.aggregation || {};
                return [['five', 5], ['four', 4], ['three', 3], ['two', 2], ['one', 1]].map(([k, n]) => ({
                    rating: n, total: Number(a[k]?.total) || 0, percent: Number(a[k]?.percentage) || 0,
                }));
            },
            get criteriaSummary() {
                return this.criterias.map((c) => {
                    const v = Number(this.criteriaStats?.[c.key]) || 0;
                    return { key: c.key, name: c.name, value: v, percent: Math.round((v / 5) * 100) };
                });
            },
            get recommendation() {
                const a = this.aggregation || {};
                const allowed = !!this.reviewSettings.allow_recommendations;
                const count = Number(a.recommendation_count ?? a.recommnendation_count ?? 0) || 0;
                const total = this.totalReviews;
                const percent = Math.min(100, Math.max(0, Number(a.recommendation_percentage ?? (total ? Math.round((count / total) * 100) : 0)) || 0));
                return { show: allowed && count > 0 && total > 0, count, total, percent };
            },
            get brandStyle() {
                const w = this.widgetSettings;
                const s = {};
                if (w.brand_color_code) s['--rvx-sf-brand'] = w.brand_color_code;
                if (w.button_font_color_code) s['--rvx-sf-brand-fg'] = w.button_font_color_code;
                if (w.star_color_code) s['--rvx-sf-star'] = w.star_color_code;
                return s;
            },
            get productTitle() { return this.productInfo?.title || this.product?.postTitle || ''; },
            get productImage() { return this.productInfo?.image || ''; },
            t(key, fallback) { return this.i18n?.[key] || fallback; },
            // Admin previews (widget settings, ReviewX → Shortcodes) run on sample
            // data: nothing is fetched or sent.
            get isDemo() { return this.mode === 'preview' || !!this.config.demo; },

            /* ================================================================ */
            async init() {
                this.$watch('filter.sort', () => this.applyFilters({ closeMenu: true }));
                await Promise.all([this.load(), this.refreshSession()]);
                await this.applyReviewLink();
            },
            /**
             * Arrived from a review email (?rvx_review={token}&rvx_item={order item}): ask the
             * server whether the link is good for this product, then fill in the customer's name
             * and email, tie the review to the order item and bring the form into view. Asked at
             * runtime, never rendered into the (cacheable) page. One widget per page handles it.
             */
            async applyReviewLink() {
                if (this.isDemo || !this.product?.id || !['widget', 'product'].includes(this.mode)) return;
                let params;
                try { params = new URLSearchParams(window.location.search); } catch (e) { return; }
                const token = params.get('rvx_review');
                const item = params.get('rvx_item');
                if (!token || !item || window.__rvxReviewLinkHandled) return;
                window.__rvxReviewLinkHandled = true;
                try {
                    const query = new URLSearchParams({ token, item, post_id: String(this.product.id) });
                    const res = await this.api(`/review-link?${query.toString()}`);
                    const link = res?.data;
                    if (!link?.valid || !link.can_review) return;
                    if (!this.form.reviewer_name) this.form.reviewer_name = link.name || '';
                    if (!this.form.reviewer_email) this.form.reviewer_email = link.email || '';
                    this.myAccountOrder = { orderId: link.order_id, orderItemUid: link.order_item, linkToken: token };
                    this.canReview = true;
                    // Wait for the review list and images above the form to settle, or the
                    // scroll lands short of the form.
                    const reveal = () => this.$root?.querySelector('.rvx-review-form__wrapper')?.scrollIntoView({ behavior: 'smooth', block: 'start' });
                    this.$nextTick(() => { reveal(); setTimeout(reveal, 700); });
                } catch (e) { /* the page works without it */ }
            },
            /**
             * The markup may come from a page cache built for a guest. When a login
             * cookie is present but the config says guest, ask the server who this is
             * (and whether they may review this product) and patch the state.
             */
            async refreshSession() {
                if (this.isDemo || this.user?.isLoggedIn || !session.hasLoginCookie(this.config)) return;
                try {
                    const pid = this.product?.id ? `?product_id=${encodeURIComponent(this.product.id)}` : '';
                    const res = await sharedFetch(`session:${this.product?.id || 0}`, () => this.api(`/session${pid}`));
                    const info = res?.data;
                    if (!info || !info.isLoggedIn) return;
                    this.user = { isLoggedIn: true, id: info.id, name: info.name, email: info.email };
                    if (typeof info.canReview === 'boolean') this.canReview = info.canReview;
                    if (!this.form.reviewer_name) this.form.reviewer_name = info.name || '';
                    if (!this.form.reviewer_email) this.form.reviewer_email = info.email || '';
                } catch (e) { /* stay a guest */ }
            },
            async load() {
                this.status = 'loading';
                if (this.mode === 'preview') return this.loadPreview();
                if (this.config.demo) return this.loadDemo();
                const settingsPromise = this.fetchSettings();
                try {
                    if (this.mode === 'all') {
                        const wantsGraph = (this.config.show?.graph ?? 'on') !== 'off';
                        const [settings] = await Promise.all([settingsPromise, wantsGraph ? this.fetchSiteInsight() : Promise.resolve()]);
                        if ((this.config.show?.list ?? 'on') === 'off') { this.listStatus = 'ready'; }
                        else await this.fetchReviews({ reset: true, perPage: this.config.params?.per_page || this.perPageFrom(settings) });
                    } else if (this.mode === 'ids') {
                        await settingsPromise;
                        await this.fetchReviews({ reset: true });
                    } else if (this.mode === 'my-account') {
                        await settingsPromise;
                        this.listStatus = 'ready';
                    } else if (this.product?.id) {
                        const wantsList = this.mode !== 'stats' && (this.config.show?.list ?? 'on') !== 'off';
                        const wantsGraph = this.mode === 'stats' || (this.config.show?.graph ?? 'on') !== 'off' || (this.config.show?.form ?? 'on') !== 'off';
                        const [settings] = await Promise.all([settingsPromise, wantsGraph ? this.fetchInsight(this.product.id) : Promise.resolve()]);
                        if (wantsList) await this.fetchReviews({ reset: true, perPage: this.perPageFrom(settings) });
                        else this.listStatus = 'ready';
                    } else if (this.mode === 'stats') {
                        // Site-wide stats ([rvx-stats post_type="…"]): no single post to ask about.
                        await Promise.all([settingsPromise, this.fetchSiteInsight()]);
                        this.listStatus = 'ready';
                    } else {
                        await settingsPromise;
                        this.listStatus = 'ready';
                    }
                    this.status = this.settings ? 'ready' : 'error';
                } catch (e) {
                    this.status = 'error';
                    this.listStatus = 'error';
                }
            },
            /* ---- admin live preview (demo data, no network) ------------------ */
            loadPreview() {
                const p = this.config.preview || {};
                this.applyPreviewSettings(p.settings || {});
                this.aggregation = p.demo?.insight?.aggregation || null;
                this.criteriaStats = p.demo?.insight?.criteria_stats || {};
                this.productInfo = p.demo?.insight?.product || null;
                this.reviews = Array.isArray(p.demo?.reviews) ? p.demo.reviews : [];
                this.meta = p.demo?.meta || {};
                this.status = 'ready';
                this.listStatus = 'ready';
            },
            /**
             * Shortcodes preview: the shortcode's own layout (`mode`, `show`, `params`)
             * over sample data, filtered and sorted locally like the API would.
             */
            loadDemo() {
                const d = this.config.demo || {};
                this.applyPreviewSettings(d.settings || {});
                this.aggregation = d.data?.insight?.aggregation || null;
                this.criteriaStats = d.data?.insight?.criteria_stats || {};
                const sample = d.data?.insight?.product || null;
                // Sample reviews, but the real product or post the shortcode points at.
                this.productInfo = sample && this.config.product?.postTitle ? { ...sample, title: this.config.product.postTitle } : sample;
                this.status = 'ready';
                if (this.mode === 'stats' || this.mode === 'my-account' || (this.config.show?.list ?? 'on') === 'off') { this.listStatus = 'ready'; return; }
                this.fetchReviews({ reset: true, perPage: this.config.params?.per_page || this.config.show?.per_page || null });
            },
            demoReviews(query) {
                let list = [...(this.config.demo?.data?.reviews || [])];
                if (this.mode === 'ids') return list.slice(0, Math.max(1, (this.config.ids || []).length));
                if (query.rating && query.rating !== 'all') list = list.filter((r) => Number(r.rating) >= Number(query.rating));
                if (query.attachment === 'with_attachment') list = list.filter((r) => (r.attachments || []).length);
                if (query.attachment === 'without_attachment') list = list.filter((r) => !(r.attachments || []).length);
                // Sample reviews are listed newest first.
                if (query.sort_by === 'oldest_first') list.reverse();
                if (query.sort_by === 'rating_desc') list.sort((a, b) => b.rating - a.rating);
                if (query.sort_by === 'rating_asc') list.sort((a, b) => a.rating - b.rating);
                const perPage = Number(query.per_page) || 0;
                return perPage ? list.slice(0, perPage) : list;
            },
            applyPreviewSettings(patch) {
                const merge = (t, src) => {
                    for (const [k, v] of Object.entries(src || {})) {
                        if (v && typeof v === 'object' && !Array.isArray(v) && t[k] && typeof t[k] === 'object' && !Array.isArray(t[k])) merge(t[k], v);
                        else t[k] = v;
                    }
                    return t;
                };
                const base = JSON.parse(JSON.stringify(this.settings || this.config.preview?.settings || {}));
                this.settings = merge(base, patch);
                this.form.criterias = Object.fromEntries(this.criterias.map((c) => [c.key, this.form.criterias?.[c.key] || 0]));
                if (this.recaptchaType === 'math' && !(this.mathCaptcha.a || this.mathCaptcha.b)) this.newMathCaptcha();
                if (this.$root) Object.entries(this.brandStyle).forEach(([k, v]) => this.$root.style.setProperty(k, v));
            },
            perPageFrom(settings) {
                return Number(this.config.show?.per_page) || Number(settings?.review_settings?.reviews?.per_page_reviews) || 10;
            },
            async fetchSettings() {
                const postType = this.product?.postType || this.config.params?.post_type || 'product';
                try {
                    const res = await sharedFetch(`settings:${postType}`, () => this.api(`/wp/settings?cpt_type=${encodeURIComponent(postType)}`));
                    this.settings = res?.data?.setting ? JSON.parse(JSON.stringify(res.data.setting)) : null;
                    if (this.settings) {
                        this.form.criterias = Object.fromEntries(this.criterias.map((c) => [c.key, 0]));
                        this.setupRecaptcha();
                        if (this.$root) Object.entries(this.brandStyle).forEach(([k, v]) => this.$root.style.setProperty(k, v));
                    }
                    return this.settings;
                } catch (e) {
                    this.settings = null;
                    throw e;
                }
            },
            async fetchInsight(productId) {
                try {
                    const res = await sharedFetch(`insight:${productId}`, () => this.api(`/${productId}/insight`));
                    this.aggregation = res?.data?.aggregation || null;
                    this.criteriaStats = res?.data?.criteria_stats || {};
                    this.productInfo = res?.data?.product || null;
                } catch (e) {
                    this.aggregation = null;
                }
            },
            async fetchSiteInsight() {
                const postType = this.config.params?.post_type || '';
                try {
                    const res = await sharedFetch(`site-insight:${postType}`, () => this.api(`/all/insight${postType ? '?post_type=' + encodeURIComponent(postType) : ''}`));
                    this.aggregation = res?.data?.aggregation || null;
                    this.criteriaStats = res?.data?.criteria_stats || {};
                } catch (e) {
                    this.aggregation = null;
                }
            },
            listQuery({ cursor = null, perPage = null } = {}) {
                const q = {};
                if (perPage || this.meta?.per_page) q.per_page = perPage || this.meta.per_page;
                if (this.appliedFilter.rating !== 'all') q.rating = this.appliedFilter.rating;
                if (this.appliedFilter.attachment !== 'both') q.attachment = this.appliedFilter.attachment;
                if (this.filter.sort && this.filter.sort !== 'newest_first') q.sort_by = this.filter.sort;
                if (cursor) q.cursor = cursor;
                if (this.mode === 'all') {
                    const p = this.config.params || {};
                    if (p.post_type) q.post_type = p.post_type;
                    if (p.rating && !q.rating) q.rating = p.rating;
                    if (p.attachment && !q.attachment) q.attachment = p.attachment;
                    if (p.sort_by && !q.sort_by) q.sort_by = p.sort_by;
                }
                return q;
            },
            async fetchReviews({ reset = false, cursor = null, perPage = null } = {}) {
                if (this.mode === 'preview') { this.listStatus = 'ready'; return; }
                if (this.config.demo) {
                    const query = this.listQuery({ perPage });
                    this.reviews = this.demoReviews(query);
                    this.meta = { per_page: query.per_page || null, next_cursor: null };
                    this.listStatus = 'ready';
                    return;
                }
                const seq = ++this.listSeq;
                if (reset) this.listStatus = 'loading'; else this.loadingMore = true;
                try {
                    let res;
                    const query = this.listQuery({ cursor, perPage });
                    const qs = new URLSearchParams(query).toString();
                    if (this.mode === 'all') {
                        res = await this.api(`/all/reviews/shortcode${qs ? '?' + qs : ''}`, { method: 'POST', body: query });
                    } else if (this.mode === 'ids') {
                        res = await this.api('/widgets/short/code/reviews', { method: 'POST', body: { review_ids: this.config.ids || [] } });
                    } else {
                        const path = this.mode === 'product' ? 'reviews/shortcode' : 'reviews';
                        res = await this.api(`/${this.product.id}/${path}${qs ? '?' + qs : ''}`);
                    }
                    if (seq !== this.listSeq) return;
                    const items = Array.isArray(res?.data?.reviews) ? res.data.reviews : [];
                    if (reset) {
                        this.reviews = items;
                    } else {
                        // Cursor pages can overlap when reviews are added mid-scroll; duplicate
                        // keys would break Alpine's keyed x-for.
                        const seen = new Set(this.reviews.map((r) => r.wp_unique_id));
                        this.reviews = [...this.reviews, ...items.filter((r) => !seen.has(r.wp_unique_id))];
                    }
                    this.meta = res?.data?.meta || {};
                    this.listStatus = 'ready';
                } catch (e) {
                    if (seq !== this.listSeq) return;
                    if (reset) this.listStatus = 'error';
                    else this.notify(this.t('generic_error', 'Something went wrong. Please try again.'), 'error');
                } finally {
                    if (seq === this.listSeq) this.loadingMore = false;
                }
            },
            loadMore() {
                const cursor = this.meta?.next_cursor;
                if (!cursor || this.loadingMore) return;
                this.fetchReviews({ cursor });
            },
            async api(path, { method = 'GET', body = null, raw = false, _retry = false, _attempt = 0 } = {}) {
                const opts = { method, headers: {}, credentials: 'same-origin', cache: 'no-store' };
                const nonce = await session.nonceFor(this.config, _retry);
                if (nonce) opts.headers['X-WP-Nonce'] = nonce;
                if (body instanceof FormData) opts.body = body;
                else if (body) { opts.headers['Content-Type'] = 'application/json'; opts.body = JSON.stringify(body); }
                // Version param defeats proxies/CDNs that ignore Cache-Control: it changes
                // whenever ReviewX invalidates its storefront cache.
                const sep = path.includes('?') ? '&' : '?';
                const url = `${this.baseRestUrl}${path}${method === 'GET' ? `${sep}_rvx=${encodeURIComponent(this.config.cacheVersion || 0)}` : ''}`;
                let res;
                try {
                    res = await fetch(url, opts);
                } catch (networkError) {
                    // Offline blip: retry reads a couple of times before showing the error state.
                    if (method === 'GET' && _attempt < 2) {
                        await new Promise((r) => setTimeout(r, 800 * (_attempt + 1)));
                        return this.api(path, { method, body, raw, _retry, _attempt: _attempt + 1 });
                    }
                    throw networkError;
                }
                // Rate limited or a gateway hiccup: back off and retry reads (never writes),
                // so the widget does not sit on loading skeletons forever.
                if (method === 'GET' && [429, 502, 503, 504].includes(res.status) && _attempt < 3) {
                    const retryAfter = Number(res.headers.get('Retry-After'));
                    const wait = Number.isFinite(retryAfter) && retryAfter > 0
                        ? Math.min(retryAfter, 10) * 1000
                        : 600 * 2 ** _attempt + Math.floor(Math.random() * 300);
                    await new Promise((r) => setTimeout(r, wait));
                    return this.api(path, { method, body, raw, _retry, _attempt: _attempt + 1 });
                }
                const json = await res.json().catch(() => ({}));
                // A member with a nonce that expired (page cached for > 24h, or a login in
                // another tab): fetch a fresh one and retry once.
                if (res.status === 403 && json?.code === 'rest_cookie_invalid_nonce' && !_retry && session.hasLoginCookie(this.config)) {
                    return this.api(path, { method, body, raw, _retry: true });
                }
                if (raw) return { ok: res.ok, status: res.status, json };
                if (!res.ok) throw Object.assign(new Error(json?.message || 'request_failed'), { status: res.status, json });
                return json;
            },

            /* ---- filters ---------------------------------------------------- */
            toggleMenu(name) { this.openMenu = this.openMenu === name ? null : name; },
            closeMenus() { this.openMenu = null; },
            applyFilters({ closeMenu = true } = {}) {
                this.appliedFilter = { rating: this.filter.rating, attachment: this.filter.attachment };
                if (closeMenu) this.openMenu = null;
                this.fetchReviews({ reset: true });
            },
            resetFilters() {
                this.filter.rating = 'all';
                this.filter.attachment = 'both';
                this.appliedFilter = { rating: 'all', attachment: 'both' };
                this.openMenu = null;
                if (this.filter.sort !== 'newest_first') this.filter.sort = 'newest_first'; // the watcher fetches
                else this.fetchReviews({ reset: true });
            },
            sortOptions() {
                const list = [];
                if (this.config.forceFilters || this.canSortTime) list.push({ value: 'newest_first', label: this.t('sort_newest', 'Newest first') }, { value: 'oldest_first', label: this.t('sort_oldest', 'Oldest first') });
                if (this.config.forceFilters || this.canSortRating) list.push({ value: 'rating_desc', label: this.t('sort_highest', 'Highest rated') }, { value: 'rating_asc', label: this.t('sort_lowest', 'Lowest rated') });
                return list;
            },
            sortLabel() {
                return (this.sortOptions().find((o) => o.value === this.filter.sort) || {}).label || this.t('sort', 'Sort');
            },
            /** Arrow-key navigation inside a menu (role=menu / radiogroup). */
            menuKey(e) {
                const items = [...e.currentTarget.querySelectorAll('[role="menuitemradio"], input[type="radio"], button')].filter((n) => !n.disabled);
                const i = items.indexOf(document.activeElement);
                if (e.key === 'ArrowDown') { e.preventDefault(); (items[i + 1] || items[0])?.focus(); }
                if (e.key === 'ArrowUp') { e.preventDefault(); (items[i - 1] || items[items.length - 1])?.focus(); }
                if (e.key === 'Escape') { this.closeMenus(); }
            },

            /* ---- display helpers ------------------------------------------- */
            reviewerName(review) {
                if (review?.is_anonymous) return this.t('anonymous', 'Anonymous');
                if (!this.reviewSettings.show_reviewer_name) return this.t('shopper', 'Shopper');
                return censorReviewerName({ isCensor: !!this.reviewSettings.censor_reviewer_name, str: review?.reviewer_name || '' });
            },
            initial(review) {
                if (review?.is_anonymous || !this.reviewSettings.show_reviewer_name) return '';
                const n = review?.reviewer_name || '';
                return n ? n.trim().charAt(0).toUpperCase() : '';
            },
            showVerified(review) { return !!(this.reviewSettings.show_verified_badge && review?.is_verified); },
            showFlag(review) { return !!(this.reviewSettings.show_reviewer_country && review?.reviewer_flag && !review?.is_anonymous); },
            excerpt(review, layout = this.layout) {
                const text = review?.feedback || '';
                if (layout === 'list') return text;
                return truncateString(text, layout === 'grid' ? 220 : 320);
            },
            isTruncated(review, layout = this.layout) {
                return this.excerpt(review, layout) !== (review?.feedback || '');
            },
            criteriaOf(review) {
                if (!this.criterias.length) return [];
                const stats = review?.criterias || {};
                return this.criterias.map((c) => ({ key: c.key, name: c.name, value: Number(stats[c.key]) || 0 })).filter((c) => c.value > 0);
            },
            fill(star, rating) { return starFill(star, rating); },
            kind(url) { return fileKind(url); },

            /* ---- detail modal ---------------------------------------------- */
            openReview(review, attachment = null) {
                this.detail = { open: true, review, attachment: attachment || review?.attachments?.[0] || null };
            },
            closeReview() { this.detail.open = false; },
            previewAttachment(url) { this.detail.attachment = url; },

            /* ---- likes ----------------------------------------------------- */
            async vote(review, preference) {
                if (!this.user?.isLoggedIn && !this.isDemo) {
                    this.notify(this.t('login_to_vote', 'Please log in to rate reviews.'), 'info');
                    return;
                }
                const before = { likes: review.likes, dislikes: review.dislikes, preference: review.preference ? { ...review.preference } : null };
                const prev = review.preference?.preference;
                if (prev === preference) {
                    if (preference === 1) review.likes = Math.max(0, review.likes - 1);
                    if (preference === 2) review.dislikes = Math.max(0, review.dislikes - 1);
                    review.preference = null;
                } else {
                    if (prev === 1) review.likes = Math.max(0, review.likes - 1);
                    if (prev === 2) review.dislikes = Math.max(0, review.dislikes - 1);
                    if (preference === 1) review.likes++;
                    if (preference === 2) review.dislikes++;
                    review.preference = { preference };
                }
                if (this.isDemo) return;
                try {
                    await this.api(`/reviews/${review.wp_unique_id}/preference`, { method: 'POST', body: { preference } });
                } catch (e) {
                    Object.assign(review, before);
                    this.notify(this.t('generic_error', 'Something went wrong. Please try again.'), 'error');
                }
            },
            voted(review, preference) { return review?.preference?.preference === preference; },

            /* ---- share ----------------------------------------------------- */
            // `scope` keeps the card's and the detail modal's menus for the same review apart.
            toggleShare(review, event = null, scope = 'card') {
                const key = scope + ':' + review.wp_unique_id;
                const open = this.shareFor !== key;
                // Flip the menu below the button when there is no room above it (top of a card
                // near the viewport top, or the first card in a masonry column).
                if (open && event?.currentTarget) {
                    const r = event.currentTarget.getBoundingClientRect();
                    this.shareDirection = { ...this.shareDirection, [key]: r.top > 260 ? 'up' : 'down' };
                }
                this.shareFor = open ? key : null;
            },
            shareUp(review, scope = 'card') { return (this.shareDirection[scope + ':' + review?.wp_unique_id] || 'up') === 'up'; },
            shareUrl(review) {
                if (review?.socials?.copylink) return review.socials.copylink;
                return window.location.href.split('#')[0];
            },
            shareLink(platform, review) {
                const url = encodeURIComponent(this.shareUrl(review));
                const text = encodeURIComponent([review?.title, review?.feedback].filter(Boolean).join('\n'));
                switch (platform) {
                    case 'facebook': return `https://www.facebook.com/sharer/sharer.php?u=${url}&quote=${text}`;
                    case 'twitter': return `https://twitter.com/intent/tweet?text=${text}&url=${url}`;
                    case 'linkedin': return `https://www.linkedin.com/shareArticle?mini=true&url=${url}&title=${encodeURIComponent(review?.title || '')}&summary=${text}`;
                    case 'reddit': return `https://www.reddit.com/submit?url=${url}&title=${text}`;
                    default: return this.shareUrl(review);
                }
            },
            async copyShareLink(review) {
                this.shareFor = null;
                try {
                    await navigator.clipboard.writeText(this.shareUrl(review));
                    this.notify(this.t('copied', 'Link copied to clipboard.'), 'success');
                } catch (e) {
                    this.notify(this.t('copy_failed', 'Could not copy the link.'), 'error');
                }
            },
            notify(message, kind = 'info') {
                clearTimeout(this.toastTimer);
                this.toast = { show: true, message, kind };
                this.toastTimer = setTimeout(() => { this.toast.show = false; }, 3200);
            },

            /* ---- form: rating ---------------------------------------------- */
            setRating(n) { this.form.rating = n; this.errors.rating = false; },
            setCriteria(key, n) { this.form.criterias = { ...this.form.criterias, [key]: n }; this.errors.rating = false; },
            ratingFor(key = null) {
                return key ? (this.hoverCriteria[key] || this.form.criterias[key] || 0) : (this.hoverRating || this.form.rating);
            },
            ratingLabel(n) {
                return this.t('rating_' + n, ['', 'Poor', 'Fair', 'Good', 'Very good', 'Excellent'][n] || '');
            },
            /** Keyboard support for the star input (radiogroup semantics). */
            ratingKey(e, key = null) {
                const current = key ? (this.form.criterias[key] || 0) : this.form.rating;
                let next = null;
                if (['ArrowRight', 'ArrowUp'].includes(e.key)) next = Math.min(5, current + 1);
                if (['ArrowLeft', 'ArrowDown'].includes(e.key)) next = Math.max(1, current - 1);
                if (/^[1-5]$/.test(e.key)) next = Number(e.key);
                if (next === null) return;
                e.preventDefault();
                if (key) this.setCriteria(key, next); else this.setRating(next);
            },

            /* ---- form: files ----------------------------------------------- */
            addFiles(list) {
                this.fileError = '';
                const incoming = Array.from(list || []);
                if (!incoming.length) return;
                if (this.files.length + incoming.length > MAX_FILES) {
                    this.fileError = this.t('too_many_files', 'You can attach up to %d files.').replace('%d', MAX_FILES);
                    return;
                }
                for (const file of incoming) {
                    const isVideo = file.type.startsWith('video');
                    if ((!isVideo && !this.reviewSettings.photo_reviews_allowed) || (isVideo && !this.reviewSettings.video_reviews_allowed)) {
                        this.fileError = this.t('file_type', 'That file type is not accepted.');
                        return;
                    }
                    if (file.size > MAX_FILE_MB * 1024 * 1024) {
                        this.fileError = this.t('file_too_big', 'Each file must be under %d MB.').replace('%d', MAX_FILE_MB);
                        return;
                    }
                }
                incoming.forEach((file) => this.files.push({ file, url: URL.createObjectURL(file), kind: file.type.startsWith('video') ? 'video' : 'image' }));
            },
            onFileInput(e) { this.addFiles(e.target.files); e.target.value = ''; },
            onDrop(e) { this.dragging = false; this.addFiles(e.dataTransfer?.files); },
            removeFile(index) {
                const f = this.files[index];
                if (f) URL.revokeObjectURL(f.url);
                this.files.splice(index, 1);
            },
            clearFiles() {
                this.files.forEach((f) => URL.revokeObjectURL(f.url));
                this.files = [];
            },

            /* ---- form: recaptcha ------------------------------------------- */
            setupRecaptcha() {
                if (this.recaptchaType === 'math') this.newMathCaptcha();
                if (this.recaptchaType === 'google') this.loadGoogleRecaptcha();
            },
            newMathCaptcha() {
                this.mathCaptcha = { a: Math.floor(Math.random() * 10), b: Math.floor(Math.random() * 10), answer: '' };
            },
            loadGoogleRecaptcha() {
                const key = this.recaptchaSiteKey;
                if (!key || document.getElementById('reviewx-recaptcha-script')) return;
                const script = document.createElement('script');
                script.id = 'reviewx-recaptcha-script';
                script.async = true;
                script.defer = true;
                if (this.recaptchaVersion === 'v2') {
                    window.reviewxRecaptchaOnLoad = () => document.dispatchEvent(new CustomEvent('rvx:recaptcha-ready'));
                    script.src = 'https://www.google.com/recaptcha/api.js?render=explicit&onload=reviewxRecaptchaOnLoad';
                } else {
                    script.src = `https://www.google.com/recaptcha/api.js?render=${encodeURIComponent(key)}`;
                }
                document.head.appendChild(script);
            },
            /** Idempotent v2 checkbox render into the given container element. */
            renderRecaptchaV2(container) {
                if (this.recaptchaVersion !== 'v2' || !this.recaptchaSiteKey || !container) return;
                const draw = () => {
                    if (typeof grecaptcha === 'undefined' || !grecaptcha.render || container.dataset.rvxRendered === '1') return;
                    container.dataset.rvxRendered = '1';
                    container.dataset.rvxWidgetId = grecaptcha.render(container, { sitekey: this.recaptchaSiteKey });
                };
                if (typeof grecaptcha !== 'undefined' && grecaptcha.render) grecaptcha.ready(draw);
                else document.addEventListener('rvx:recaptcha-ready', draw, { once: true });
            },
            resetRecaptcha() {
                if (typeof grecaptcha === 'undefined') return;
                const c = this.$root?.querySelector('[data-rvx-widget-id]');
                if (c) { try { grecaptcha.reset(Number(c.dataset.rvxWidgetId)); } catch (e) { /* widget gone */ } }
            },
            async recaptchaTokenFor() {
                if (this.recaptchaType !== 'google') return null;
                const key = this.recaptchaSiteKey;
                if (!key || typeof grecaptcha === 'undefined') return null;
                try {
                    if (this.recaptchaVersion === 'v2') {
                        const c = this.$root?.querySelector('[data-rvx-widget-id]');
                        return c ? (grecaptcha.getResponse(Number(c.dataset.rvxWidgetId)) || null) : null;
                    }
                    return await new Promise((resolve, reject) => grecaptcha.ready(() => grecaptcha.execute(key, { action: 'submit_review' }).then(resolve, reject)));
                } catch (e) {
                    return null;
                }
            },

            /* ---- form: validation + submit --------------------------------- */
            validate() {
                const errors = {};
                const s = this.reviewSettings;
                if (this.criterias.length) {
                    if (this.criterias.some((c) => !(this.form.criterias[c.key] > 0))) errors.rating = true;
                } else if (!(this.form.rating > 0)) {
                    errors.rating = true;
                }
                if (s.allow_review_titles && !this.form.title.trim()) errors.title = true;
                if (!this.form.feedback.trim()) errors.feedback = true;
                if (!this.user?.isLoggedIn) {
                    if (!this.form.reviewer_name.trim()) errors.reviewer_name = true;
                    if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(this.form.reviewer_email.trim())) errors.reviewer_email = true;
                }
                if (s.show_consent_checkbox?.enabled && !this.form.consent) errors.consent = true;
                if (this.recaptchaType === 'math' && parseInt(this.mathCaptcha.answer, 10) !== this.mathCaptcha.a + this.mathCaptcha.b) errors.captcha = true;
                this.errors = errors;
                return Object.keys(errors).length === 0;
            },
            clearError(field) { if (this.errors[field]) this.errors = { ...this.errors, [field]: false }; },
            async submit() {
                if (this.form.honeypot || this.submitting) return;
                this.submitError = '';
                if (!this.validate()) {
                    this.$nextTick(() => this.$root?.querySelector('[aria-invalid="true"]')?.scrollIntoView({ behavior: 'smooth', block: 'center' }));
                    return;
                }
                if (this.recaptchaType === 'google') {
                    this.recaptchaToken = await this.recaptchaTokenFor();
                    if (!this.recaptchaToken) { this.errors = { ...this.errors, captcha: true }; return; }
                }
                this.submitting = true;
                const s = this.reviewSettings;
                const payload = new FormData();
                payload.append('wp_post_id', this.productInfo?.wp_id || this.product?.id);
                payload.append('feedback', this.form.feedback.trim());
                payload.append('reviewer_name', this.user?.isLoggedIn ? (this.user.name || '') : this.form.reviewer_name.trim());
                payload.append('reviewer_email', this.user?.isLoggedIn ? (this.user.email || '') : this.form.reviewer_email.trim());
                payload.append('user_id', this.user?.isLoggedIn ? (this.user.id || 0) : 0);
                payload.append('is_anonymous', s.anonymous_reviews_allowed && this.form.is_anonymous ? 'true' : 'false');
                payload.append('is_recommended', s.allow_recommendations ? this.form.is_recommended : 'false');
                payload.append('honeypot', '');
                if (s.allow_review_titles) payload.append('title', this.form.title.trim());
                if (this.criterias.length) {
                    Object.entries(this.form.criterias).forEach(([k, v]) => payload.append(`criterias[${k}]`, v));
                    const vals = Object.values(this.form.criterias).map(Number).filter((n) => n > 0);
                    payload.append('rating', vals.length ? (vals.reduce((a, b) => a + b, 0) / vals.length).toFixed(2) : 0);
                } else {
                    payload.append('rating', this.form.rating);
                }
                if (s.show_consent_checkbox?.enabled) payload.append('consent', this.form.consent ? 'true' : 'false');
                if (this.mediaAllowed) this.files.forEach((f, i) => payload.append(`attachments[${i}]`, f.file));
                if (this.mode === 'my-account') payload.append('source', 'my_account');
                // The order line this review is for: set from My Account or from a review email link
                // (applyReviewLink), so the review is tied to the order and its emails stop.
                if (this.myAccountOrder?.orderId) payload.append('order_id', this.myAccountOrder.orderId);
                if (this.myAccountOrder?.orderItemUid) payload.append('order_item_wp_unique_id', this.myAccountOrder.orderItemUid);
                // Lets a guest buyer from the email submit on a "verified buyers only" store.
                if (this.myAccountOrder?.linkToken) payload.append('review_link_token', this.myAccountOrder.linkToken);
                if (this.recaptchaToken) { payload.append('recaptcha_token', this.recaptchaToken); this.recaptchaToken = null; }

                if (this.isDemo) {
                    this.submitting = false;
                    this.afterSubmit();
                    return;
                }
                try {
                    const { ok, json } = await this.api('/reviews', { method: 'POST', body: payload, raw: true });
                    if (!ok) {
                        const code = json?.data?.error;
                        if (code === 'recaptcha_failed' || json?.data?.recaptcha === false) {
                            this.errors = { ...this.errors, captcha: true };
                            this.resetRecaptcha();
                        } else if (code === 'consent_required') {
                            this.errors = { ...this.errors, consent: true };
                        } else {
                            this.submitError = (typeof json?.message === 'string' && json.message && json.message !== 'failed')
                                ? json.message
                                : this.t('submit_failed', 'Your review could not be submitted. Please try again.');
                        }
                        return;
                    }
                    this.afterSubmit();
                } catch (e) {
                    this.submitError = this.t('submit_failed', 'Your review could not be submitted. Please try again.');
                } finally {
                    this.submitting = false;
                }
            },
            afterSubmit() {
                this.form = freshForm(this.user);
                this.form.criterias = Object.fromEntries(this.criterias.map((c) => [c.key, 0]));
                this.errors = {};
                this.clearFiles();
                if (this.recaptchaType === 'math') this.newMathCaptcha();
                if (this.recaptchaType === 'google') this.resetRecaptcha();
                this.successOpen = true;
                this.$dispatch('rvx:review-submitted');
                if (this.reviewSettings.auto_approve_reviews && this.product?.id && this.mode !== 'my-account') {
                    shared.delete(`insight:${this.product.id}`);
                    this.fetchInsight(this.product.id);
                    this.fetchReviews({ reset: true });
                }
            },
            closeSuccess() {
                this.successOpen = false;
                this.$dispatch('rvx:success-closed');
            },

            /* ---- my account ------------------------------------------------ */
            async selectMyAccountProduct(productId, order = null) {
                this.myAccountOrder = order;
                this.product = { ...this.product, id: productId };
                this.status = 'loading';
                shared.delete(`insight:${productId}`);
                await this.fetchInsight(productId);
                this.status = this.settings ? 'ready' : 'error';
            },
        };
    }

    window.rvxStorefront = rvxStorefront;
    if (window.rvxRegisterAlpineComponent) window.rvxRegisterAlpineComponent('rvxStorefront', rvxStorefront);

    /* ---- My Account orders table glue ------------------------------------ */
    window.rvxMyAccountOpenForm = function (productId, order) {
        const root = document.querySelector('[data-rvx-view="my-account"]');
        if (!root || !window.Alpine) return;
        const data = window.Alpine.$data(root);
        if (data && data.selectMyAccountProduct) data.selectMyAccountProduct(Number(productId), order);
    };
})();
