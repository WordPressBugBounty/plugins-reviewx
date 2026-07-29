window.__reviewXState__ = function () {
    return {
        rvxAttributes: {
            // settings: {
            //     isVerified: 'no',
            // },
            product: {
                id: null,
                postType: 'product',
            },
            userInfo: {
                isLoggedIn: null,
                id: null,
                name: null,
                email: null,
                isVerified: false,
            },
            baseDomain: '',
            baseRestUrl: '',
            formLevelData: {}
        },
        newReview: {
            rating: 5,
            reviewer_email: '',
            reviewer_name: '',
            is_anonymous: false,
            consent: false,
            title: '',
            feedback: '',
            is_recommended: 'true',
            honeypot: ''
        },
        mathCaptcha: {
            num1: 0,
            num2: 0,
            answer: ''
        },
        isRvxUserLoggedIn: false,
        isRvxUserVerified: false,
        isMyAccountForm: false,
        fetchReviewsIsLoading: true,
        isReviewSubmitting: false,
        fetchReviewsSettingsIsLoading: false,
        haveReviews: false,
        isFiltering: false,
        reviewsData: null,
        reviewsAllData: null,
        reviewListShortCodeData: null,
        reviewWithReviewIdsShortCodeData: null,
        reviewSettingsData: undefined,
        reviewAggregationData: null,
        isLoadMoreReviews: false,
        isLoadMoreAllReviews: false,
        layoutView: 'list',
        formatAggregations: [],
        formatMultiCriteriaAggregations: [],
        multiCriteriaRatings: [],
        attachmentFiles: [],
        showReviewSuccessModal: false,
        showReviewDetailsModal: false,
        selectedReviewDetails: {},
        storeFrontReviewQuery: {},
        storeFrontAllReviewQuery: {},
        storeFrontAllReviewParams: {},
        storeFrontReviewListShortcodeQuery: {},
        storeFrontValidation: {
            isValidReviewTitle: false,
            isValidReviewFeedback: false,
            isValidReviewerName: false,
            isValidReviewerEmail: false,
            isNotRobot: false,
            reviewSubmitFailed: false,
            isAcceptConsent: false
        },
        showErrorToastMessage: false,
        errorToastMessage: '',

        rvxAttributesDataSetHandler(rvxAttributes) {
            this.rvxAttributes = {
                ...this.rvxAttributes,
                ...rvxAttributes,
                baseDomain: `${rvxAttributes.domain.baseDomain}/wp-json/reviewx/api/v1/storefront`,
                baseRestUrl: `${rvxAttributes.domain.baseRestUrl}/api/v1/storefront`
            }
            this.isRvxUserLoggedIn = this.rvxAttributes?.userInfo?.isLoggedIn ? true : false
            this.isRvxUserVerified = this.rvxAttributes?.userInfo?.isVerified ? true : false
        },
        selectedReviewDetailsHandler(review) {
            this.selectedReviewDetails = review
            this.showReviewDetailsModal = true
        },
        appendReviews(newRes) {
            this.reviewsData = {
                ...this.reviewsData,
                data: {
                    ...this.reviewsData.data,
                    reviews: [
                        ...this.reviewsData.data.reviews,
                        ...newRes.data.reviews],
                    meta: { ...this.reviewsData.data.meta, ...newRes.data.meta },
                }
            };
        },
        appendAllReviews(newRes) {
            this.reviewsAllData = {
                ...this.reviewsAllData,
                data: {
                    ...this.reviewsAllData.data,
                    reviews: [
                        ...this.reviewsAllData.data.reviews,
                        ...newRes.data.reviews],
                    meta: { ...this.reviewsAllData.data.meta, ...newRes.data.meta },
                }
            };
        },
        async fetchReviews({ query, loadMoreReview, productId }) {
            if (loadMoreReview) {
                this.isLoadMoreReviews = true
            } else {
                this.fetchReviewsIsLoading = true;
            }
            let queryParams;
            if (query) {
                const newQuery = {
                    ...query
                }
                queryParams = this.generateQueryParams(newQuery)
            }
            try {
                const url = `${this.rvxAttributes.baseRestUrl}/${productId}/reviews${queryParams ? '?' + queryParams : ''}`;
                const data = await fetch(url);
                const res = await data.json();
                if (loadMoreReview && this.reviewsData?.data?.reviews?.length) {
                    this.appendReviews(res);
                } else {
                    this.reviewsData = res;
                    this.reviewListShortCodeData = res;
                    this.haveReviews = !!(res?.data?.reviews?.length);
                }
            } catch (e) {
                // console.log('Error fetching reviews:', e);
            } finally {
                this.fetchReviewsIsLoading = false;
                this.isLoadMoreReviews = false
            }
        },
        async fetchReviewsListShortcode({ query, loadMoreReview, productId }) {
            if (loadMoreReview) {
                this.isLoadMoreReviews = true
            } else {
                this.fetchReviewsIsLoading = true;
            }
            let queryParams;
            if (query) {
                const newQuery = {
                    ...query
                }
                queryParams = this.generateQueryParams(newQuery)
            }
            try {
                const url = `${this.rvxAttributes.baseRestUrl}/${productId}/reviews/shortcode${queryParams ? '?' + queryParams : ''}`;
                // console.log('URL =====', url)
                const data = await fetch(url);
                const res = await data.json();
                if (loadMoreReview && this.reviewsData?.data?.reviews?.length) {
                    this.appendReviews(res);
                } else {
                    this.reviewsData = res;
                    this.reviewListShortCodeData = res;
                    this.haveReviews = !!(res?.data?.reviews?.length);
                }
            } catch (e) {
                // console.log('Error fetching reviews:', e);
            } finally {
                this.fetchReviewsIsLoading = false;
                this.isLoadMoreReviews = false
            }
        },

        // //////////////////////////
        // async fetchReviewListShortCodes(ids) {
        //     this.fetchReviewsIsLoading = true;
        //     const reviewListShortCodeIds = ids?.[0]
        //     if (!reviewListShortCodeIds) return
        //     try {
        //         const url = `${this.rvxAttributes.baseRestUrl}/${reviewListShortCodeIds}/reviews`;
        //         const data = await fetch(url);
        //         const res = await data.json();
        //         if (!res?.data?.reviews?.length) {
        //             this.haveReviews = true; // No more reviews available
        //         } else {
        //             this.reviewListShortCodeData = res;
        //         }
        //     } catch (e) {
        //         console.log('Error fetching reviews:', e);
        //     } finally {
        //         this.fetchReviewsIsLoading = false;
        //     }
        // },
        // //////////////////////////

        async fetchAllReviewListShortCodes({ query, loadMoreReview }) {
            if (loadMoreReview) {
                this.isLoadMoreAllReviews = true
            } else {
                this.fetchReviewsIsLoading = true;
            }
            let queryParams;
            if (query) {
                const newQuery = {
                    ...query
                }
                queryParams = this.generateQueryParams(newQuery)
            }
            try {
                const params = {}

                // Only include if value is a non-empty string
                if (typeof this.storeFrontAllReviewParams?.post_type === 'string' && this.storeFrontAllReviewParams.post_type.trim() !== '') {
                    params.post_type = this.storeFrontAllReviewParams.post_type.trim()
                }
                if (typeof this.storeFrontAllReviewParams?.sort_by === 'string' && this.storeFrontAllReviewParams.sort_by.trim() !== '') {
                    params.sort_by = this.storeFrontAllReviewParams.sort_by.trim()
                }
                if (typeof this.storeFrontAllReviewParams?.rating === 'string' && this.storeFrontAllReviewParams.rating.trim() !== '') {
                    params.rating = this.storeFrontAllReviewParams.rating.trim()
                }
                if (typeof this.storeFrontAllReviewParams?.attachment === 'string' && this.storeFrontAllReviewParams.attachment.trim() !== '') {
                    params.attachment = this.storeFrontAllReviewParams.attachment.trim()
                }
                if (this.storeFrontAllReviewParams?.per_page) {
                    params.per_page = this.storeFrontAllReviewParams.per_page
                }

                // Build query string for dynamic params
                const dynamicParams = new URLSearchParams(params).toString()

                let queryString = ''

                if (dynamicParams && queryParams) {
                    queryString = `?${dynamicParams}&${queryParams}`
                } else if (dynamicParams) {
                    queryString = `?${dynamicParams}`
                } else if (queryParams) {
                    queryString = `?${queryParams}`
                }

                const url = `${this.rvxAttributes.baseRestUrl}/all/reviews/shortcode${queryString}`

                const data = await fetch(url, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify(query),
                })
                const res = await data.json()


                if (loadMoreReview && this.reviewsAllData?.data?.reviews?.length) {
                    this.appendAllReviews(res);
                } else {
                    this.reviewsAllData = res;
                    this.haveReviews = !!(res?.data?.reviews?.length);
                }
            } catch (e) {
                console.log('Error fetching reviews:', e);
            } finally {
                this.fetchReviewsIsLoading = false;
                this.isLoadMoreAllReviews = false
            }
        },

        async fetchReviewListWithIdsShortCodes(ids) {
            this.fetchReviewsIsLoading = true;
            const reviewsShortCodeIds = ids
            if (!reviewsShortCodeIds?.length) return
            const payload = {
                review_ids: reviewsShortCodeIds
            }
            try {
                const url = `${this.rvxAttributes.baseRestUrl}/widgets/short/code/reviews`;
                const data = await fetch(url, {
                    method: 'POST',
                    body: JSON.stringify(payload),
                    headers: {
                        'Content-Type': 'application/json'
                    }
                });
                const res = await data.json();
                // console.log('res =====', res)
                if (!res?.data?.reviews?.length) {
                    this.haveReviews = true; // No more reviews available
                } else {
                    this.reviewWithReviewIdsShortCodeData = res;
                }
            } catch (e) {
                console.log('Error fetching reviews:', e);
            } finally {
                this.fetchReviewsIsLoading = false;
            }
        },
        loadMoreReviewHandler() {
            // this.isLoadMoreReviews = true;
            const cursor = this.reviewsData?.data?.meta?.next_cursor;
            if (cursor) {
                this.storeFrontReviewQuery = {
                    ...this.storeFrontReviewQuery,
                    cursor
                };
                this.fetchReviews({
                    query: this.storeFrontReviewQuery,
                    loadMoreReview: true,
                    productId: this.rvxAttributes?.product?.id
                });
            }
        },
        loadMoreReviewAllHandler() {
            // this.isLoadMoreAllReviews = true;
            const cursor = this.reviewsAllData?.data?.meta?.next_cursor;
            if (cursor) {
                this.storeFrontAllReviewQuery = {
                    ...this.storeFrontAllReviewQuery,
                    cursor
                };
                this.fetchAllReviewListShortCodes({
                    query: this.storeFrontAllReviewQuery,
                    loadMoreReview: true,
                });
            }
        },
        async fetchReviewListShortcodeReviews({ query, loadMoreReview, productId }) {
            if (loadMoreReview) {
                this.isLoadMoreReviews = true;
            } else {
                this.fetchReviewsIsLoading = true;
            }
            let queryParams;
            if (query) {
                const newQuery = { ...query };
                queryParams = this.generateQueryParams(newQuery);
            }
            try {
                const url = `${this.rvxAttributes.baseRestUrl}/${productId}/reviews${queryParams ? '?' + queryParams : ''}`;
                const data = await fetch(url);
                const res = await data.json();

                if (loadMoreReview) {
                    // Append new reviews to existing data
                    if (this.reviewListShortCodeData?.data?.reviews) {
                        this.reviewListShortCodeData = {
                            ...this.reviewListShortCodeData,
                            data: {
                                ...this.reviewListShortCodeData.data,
                                reviews: [...this.reviewListShortCodeData.data.reviews, ...res.data.reviews],
                                meta: res.data.meta // Update next_cursor
                            }
                        };
                    } else {
                        this.reviewListShortCodeData = res;
                    }
                } else {
                    // Initial load
                    this.reviewListShortCodeData = res;
                    this.haveReviews = !!(res?.data?.reviews?.length);
                }
            } catch (e) {
                console.log('Error fetching reviews:', e);
            } finally {
                this.fetchReviewsIsLoading = false;
                this.isLoadMoreReviews = false;
            }
        },
        async fetchAllReviewListShortcodeReviews({ query, loadMoreReview }) {
            if (loadMoreReview) {
                this.isLoadMoreAllReviews = true;
            } else {
                this.fetchReviewsIsLoading = true;
            }
            let queryParams;
            if (query) {
                queryParams = query;
            }
            try {
                const url = `${this.rvxAttributes.baseRestUrl}/all/reviews/shortcode`;
                const data = await fetch(url, {
                    method: 'POST', // Use POST instead of GET
                    headers: {
                        'Content-Type': 'application/json',
                    },
                    body: JSON.stringify(queryParams),
                });
                const res = await data.json();

                if (loadMoreReview) {
                    // Append new reviews to existing data
                    if (this.reviewListShortCodeData?.data?.reviews) {
                        this.reviewListShortCodeData = {
                            ...this.reviewListShortCodeData,
                            data: {
                                ...this.reviewListShortCodeData.data,
                                reviews: [...this.reviewListShortCodeData.data.reviews, ...res.data.reviews],
                                meta: res.data.meta // Update next_cursor
                            }
                        };
                    } else {
                        this.reviewListShortCodeData = res;
                    }
                } else {
                    // Initial load
                    this.reviewListShortCodeData = res;
                    this.haveReviews = !!(res?.data?.reviews?.length);
                }
            } catch (e) {
                console.log('Error fetching reviews:', e);
            } finally {
                this.fetchReviewsIsLoading = false;
                this.isLoadMoreAllReviews = false;
            }
        },
        loadMoreReviewListShortcodeHandler() {
            const cursor = this.reviewListShortCodeData?.data?.meta?.next_cursor;
            if (cursor) {
                this.storeFrontReviewListShortcodeQuery = {
                    ...this.storeFrontReviewListShortcodeQuery,
                    cursor
                };
                this.fetchReviewListShortcodeReviews({
                    query: this.storeFrontReviewListShortcodeQuery,
                    loadMoreReview: true,
                    productId: this.reviewListShortCodeData?.data?.reviews[0]?.product_wp_id
                });
                console.log('Product ID: ', storeFrontReviewListShortcodeQuery);
            }
        },
        loadMoreAllReviewListShortcodeHandler() {
            const cursor = this.reviewListShortCodeData?.data?.meta?.next_cursor;
            const per_page = this.reviewListShortCodeData?.data?.meta?.per_page;

            if (cursor) {
                this.storeFrontReviewListShortcodeQuery = {
                    ...this.storeFrontReviewListShortcodeQuery,
                    cursor,
                    per_page
                };
                this.fetchAllReviewListShortcodeReviews({
                    query: this.storeFrontReviewListShortcodeQuery,
                    loadMoreReview: true
                });
                console.log('Product ID: ', storeFrontReviewListShortcodeQuery);
            }
        },
        async fetchReviewsSettings() {
            this.fetchReviewsSettingsIsLoading = true;
            let postType = this.rvxAttributes?.product?.postType ? this.rvxAttributes?.product?.postType : 'product';
            try {
                const data = await fetch(`${this.rvxAttributes.baseRestUrl}/wp/settings${'?cpt_type=' + postType}`);
                const res = await data.json();
                this.reviewSettingsData = res;
                this.layoutView = res?.data.setting?.widget_settings?.outline?.layout_type
                // console.log('Settings:', res);
                if (res?.data?.setting?.review_settings) {
                    this.multiCriteriaRatings = this.createMultiCriteriaRatingObject({
                        criterias: res?.data.setting.review_settings.reviews.multicriteria.criterias
                    })
                }

                if (res.data.setting.review_settings?.reviews?.recaptcha?.enabled) {
                    const recaptchaType = res.data.setting.review_settings?.reviews?.recaptcha?.type || 'math';
                    if (recaptchaType === 'google') {
                        const siteKey = res.data.setting.security_settings?.google_recaptcha?.site_key;
                        const version = res.data.setting.security_settings?.google_recaptcha?.version || 'v3';
                        if (siteKey) {
                            const script = document.createElement('script');
                            if (version === 'v2') {
                                script.src = `https://www.google.com/recaptcha/api.js?render=explicit`;
                                window.onRecaptchaLoadCallback = () => {
                                    setTimeout(() => {
                                        const el = document.getElementById('reviewx-recaptcha-v2-container');
                                        if (el) {
                                            window.reviewxRecaptchaWidgetId = grecaptcha.render(el, { 'sitekey': siteKey });
                                        }
                                    }, 100);
                                };
                                script.src += '&onload=onRecaptchaLoadCallback';
                            } else {
                                script.src = `https://www.google.com/recaptcha/api.js?render=${siteKey}`;
                            }
                            document.head.appendChild(script);
                        }
                    } else if (recaptchaType === 'math') {
                        this.mathCaptcha.num1 = Math.floor(Math.random() * 10);
                        this.mathCaptcha.num2 = Math.floor(Math.random() * 10);
                        this.mathCaptcha.answer = '';
                    }
                }
            } catch (e) {
                console.log('Error fetching settings:', e);
            } finally {
                this.fetchReviewsSettingsIsLoading = false;
            }
        },
        async fetchReviewsAggregation({ productId }) {
            // console.log('Fetching review Aggregation');
            this.fetchReviewsSettingsIsLoading = true;
            try {
                const data = await fetch(`${this.rvxAttributes.baseRestUrl}/${productId}/insight`);
                const res = await data.json();
                if (res.data?.aggregation) {
                    this.formatAggregations = [
                        {
                            rating: 5,
                            total: res?.data?.aggregation.five.total,
                            percent: res?.data.aggregation.five.percentage
                        },
                        {
                            rating: 4,
                            total: res?.data?.aggregation.four.total,
                            percent: res?.data.aggregation.four.percentage
                        },
                        {
                            rating: 3,
                            total: res?.data?.aggregation.three.total,
                            percent: res?.data.aggregation.three.percentage
                        },
                        {
                            rating: 2,
                            total: res?.data?.aggregation.two.total,
                            percent: res?.data.aggregation.two.percentage
                        },
                        {
                            rating: 1,
                            total: res?.data?.aggregation.one.total,
                            percent: res?.data.aggregation.one.percentage
                        },
                    ]
                    this.formatMultiCriteriaAggregations = this.formattedMultiCriteriaAggregation({
                        criteriaStats: res.data.criteria_stats,
                        criterias: this.reviewSettingsData.data.setting.review_settings.reviews.multicriteria.criterias,
                        totalAvaReview: res.data?.aggregation.total_avg_review
                    })
                }
                this.reviewAggregationData = res;

            } catch (e) {
                console.log('Error fetching settings:', e);
            } finally {
                this.fetchReviewsSettingsIsLoading = false;
            }
        },
        formattedMultiCriteriaAggregation({ criteriaStats, criterias, totalAvaReview, percentDefaultValue = 5 }) {
            return criterias?.map((criteria) => {
                const total = criteriaStats[criteria.key] || 0;
                let modifyTotal
                if (total === 0 && totalAvaReview > 0) {
                    modifyTotal = totalAvaReview
                } else {
                    modifyTotal = total
                }
                const percent = (modifyTotal / percentDefaultValue) * 100;
                return {
                    key: criteria.key,
                    name: criteria.name,
                    total: modifyTotal,
                    // total,
                    percent,
                };
            });
        },
        createMultiCriteriaRatingObject({ criterias, criteriaStats, existingRating }) {
            const newCriterial = criterias.map((criteria) => {
                if (criteriaStats) {
                    let rating;
                    const getRating = criteriaStats?.[criteria.key];
                    if (getRating) {
                        rating = getRating;
                    } else if (existingRating) {
                        rating = Number(existingRating);
                    } else {
                        rating = 5
                    }
                    return {
                        ...criteria,
                        rating,
                    };
                } else {
                    return {
                        ...criteria,
                        rating: 5,
                    };
                }
            });
            return newCriterial;
        },
        notifyAttachmentAdded(files) {
            this.attachmentFiles = files.blobFiles
        },
        multiCriteriaRatingsToObject(array) {
            return array.reduce((acc, curr) => {
                acc[curr.key] = curr.rating;
                return acc;
            }, {});
        },
        googleRecaptchaVerify() {
            return new Promise((resolve, reject) => {
                const siteKey = this.reviewSettingsData?.data?.setting.security_settings?.google_recaptcha?.site_key;
                const version = this.reviewSettingsData?.data?.setting.security_settings?.google_recaptcha?.version || 'v3';
                if (!siteKey || !grecaptcha) {
                    return reject('Recaptcha or site key is not defined');
                }
                const baseAPIEndPoint = this.rvxAttributes.baseRestUrl;
                
                if (version === 'v2') {
                    if (window.reviewxRecaptchaWidgetId !== undefined) {
                        const token = grecaptcha.getResponse(window.reviewxRecaptchaWidgetId);
                        if (!token) {
                            return resolve({ result: false });
                        }
                        const payload = { token };
                        fetch(`${baseAPIEndPoint}/google/recaptcha/verify`, {
                            method: 'post',
                            body: JSON.stringify(payload),
                            headers: { 'Content-Type': 'application/json' }
                        }).then(data => data.json()).then(res => resolve(res)).catch(e => resolve({ result: false }));
                    } else {
                        resolve({ result: false });
                    }
                } else {
                    grecaptcha.ready(function () {
                        grecaptcha.execute(siteKey, { action: 'submit' }).then(async function (token) {
                            try {
                                const payload = { token };
                                const data = await fetch(`${baseAPIEndPoint}/google/recaptcha/verify`, {
                                    method: 'post',
                                    body: JSON.stringify(payload),
                                    headers: { 'Content-Type': 'application/json' }
                                });
                                const res = await data.json();
                                resolve(res);
                            } catch (e) {
                                resolve({ result: false });
                            }
                        }).catch(function (error) {
                            console.error('Recaptcha error:', error);
                            resolve({ result: false });
                        });
                    });
                }
            });
        },
        checkValidity(field) {
            this.storeFrontValidation[field] = !!this.newReview[field];
        },
        async fetchUserIPAddress() {
            try {
                const response = await fetch('https://api.ipify.org?format=json');
                const data = await response.json();
                // console.log('Your IP address is:', data.ip);
                return data.ip;
            } catch (error) {
                console.error('Error fetching IP address:', error);
                return null; // Handle error as needed
            }
        },
        async reviewFormValidation() {
            let isValid = true;
            const allowReviewTitle = this.reviewSettingsData?.data?.setting?.review_settings.reviews.allow_review_titles
            this.storeFrontValidation = {
                isValidReviewTitle: false,
                isValidReviewFeedback: false,
                isValidReviewerName: false,
                isValidReviewerEmail: false,
                isNotRobot: false,
                reviewSubmitFailed: false,
                isAcceptConsent: false
            }

            if (this.reviewSettingsData?.data?.setting.review_settings?.reviews?.recaptcha?.enabled) {
                const recaptchaType = this.reviewSettingsData?.data?.setting.review_settings?.reviews?.recaptcha?.type || 'math';
                if (recaptchaType === 'google') {
                    const res = await this.googleRecaptchaVerify()
                    this.storeFrontValidation.isNotRobot = !res.result;
                    isValid = res.result;
                } else if (recaptchaType === 'math') {
                    if (parseInt(this.mathCaptcha.answer) !== (this.mathCaptcha.num1 + this.mathCaptcha.num2)) {
                        this.storeFrontValidation.isNotRobot = true;
                        isValid = false;
                    } else {
                        this.storeFrontValidation.isNotRobot = false;
                    }
                }
            }
            if (this.reviewSettingsData?.data?.setting.review_settings?.reviews?.show_consent_checkbox?.enabled && !this.newReview.consent) {
                this.storeFrontValidation.isAcceptConsent = true;
                isValid = false;
            }

            if (this.isRvxUserLoggedIn) {
                if (allowReviewTitle && !this.newReview.title) {
                    this.storeFrontValidation.isValidReviewTitle = true;
                    isValid = false;
                }
                if (!this.newReview.feedback) {
                    this.storeFrontValidation.isValidReviewFeedback = true;
                    isValid = false;
                }
            } else {
                if (allowReviewTitle && !this.newReview.title) {
                    this.storeFrontValidation.isValidReviewTitle = true;

                    isValid = false;
                }
                if (!this.newReview.feedback) {
                    this.storeFrontValidation.isValidReviewFeedback = true;
                    isValid = false;
                }

                if (!this.newReview.reviewer_name) {
                    this.storeFrontValidation.isValidReviewerName = true;
                    isValid = false;
                }
                if (!this.newReview.reviewer_email) {
                    this.storeFrontValidation.isValidReviewerEmail = true;
                    isValid = false;
                }
            }

            return isValid
        },
        async reviewSubmitHandler() {
            if (this.newReview.honeypot) return;
            const result = await this.reviewFormValidation()
            console.log('validate result ===========', result)
            const userIP = await this.fetchUserIPAddress()
            if (!result) return
            this.isReviewSubmitting = true
            const newCriterias = this.multiCriteriaRatingsToObject(this.multiCriteriaRatings)
            const updatedReviewPayload = {
                feedback: this.newReview.feedback,
                reviewer_name: this.isRvxUserLoggedIn ? this.rvxAttributes.userInfo?.name : this.newReview.reviewer_name,
                reviewer_email: this.isRvxUserLoggedIn ? this.rvxAttributes.userInfo?.email : this.newReview.reviewer_email,
                user_id: this.isRvxUserLoggedIn ? this.rvxAttributes.userInfo?.id : 0,
                criterias: newCriterias,
                rating: this.newReview.rating,
                is_anonymous: this.newReview.is_anonymous,
                wp_post_id: this.reviewAggregationData?.data?.product?.wp_id,
                ip: userIP ?? '0.0.0.0'
            }
            if (this.reviewSettingsData?.data?.setting?.review_settings.reviews.allow_recommendations) {
                updatedReviewPayload.is_recommended = this.newReview.is_recommended;
            }

            if (this.reviewSettingsData?.data?.setting?.review_settings.reviews.allow_review_titles) {
                updatedReviewPayload.title = this.newReview.title;
            }

            if (this.reviewSettingsData?.data?.setting?.review_settings.reviews.photo_reviews_allowed && this.attachmentFiles.length) {
                updatedReviewPayload.attachments = this.attachmentFiles;
            }

            if (this.isMyAccountForm) {
                updatedReviewPayload.source = 'my_account';
            }

            const payload = this.generateFormData({ objectData: updatedReviewPayload })
            // payload.forEach((value, key) => {
            //     if (value instanceof File) {
            //         console.log(
            //             `${key}: [File] Name: ${value.name}, Size: ${value.size}, Type: ${value.type}`
            //         );
            //     } else {
            //         console.log(`${key}: ${value}`);
            //     }
            // });
            try {
                const data = await fetch(`${this.rvxAttributes.baseRestUrl}/reviews`, {
                    method: 'post',
                    body: payload,
                })
                const res = await data.json()
                // console.log('res =====', res.code)
                // if(res.code)
                this.notifyReviewAdded()

                this.newReview = {
                    rating: 5,
                    reviewer_name: this.isRvxUserLoggedIn ? this.rvxAttributes.userInfo?.name : '',
                    reviewer_email: this.isRvxUserLoggedIn ? this.rvxAttributes.userInfo?.email : '',
                    is_anonymous: false,
                    consent: false,
                    title: '',
                    feedback: '',
                    is_recommended: 'true',
                    honeypot: ''
                }

                const submittedRecaptchaType = this.reviewSettingsData?.data?.setting.review_settings?.reviews?.recaptcha?.type || 'math';
                if (submittedRecaptchaType === 'math') {
                    this.mathCaptcha.num1 = Math.floor(Math.random() * 10);
                    this.mathCaptcha.num2 = Math.floor(Math.random() * 10);
                    this.mathCaptcha.answer = '';
                }

                this.showReviewSuccessModal = true
                document.getElementById('rvx-storefront-widget').scrollIntoView({ behavior: 'smooth' });
                if (this.reviewSettingsData?.data?.setting?.review_settings?.reviews?.auto_approve_reviews) {
                    await this.fetchReviews({ productId: this.rvxAttributes?.product?.id });
                }
            } catch (error) {
                console.log('error ======', error);
            } finally {
                this.isReviewSubmitting = false
            }
        },
        notifyReviewAdded() {
            this.$dispatch('notify-review-added', { message: 'Success' });
        },
        generateQueryParams(params) {
            const queryParams = new URLSearchParams();
            for (const key in params) {
                if (params.hasOwnProperty(key)) {
                    let value = params[key];
                    // Handle array values by appending multiple times with the same key
                    if (Array.isArray(value)) {
                        value.forEach((item) => queryParams.append(key, item));
                    } else if (value !== null && value !== undefined) {
                        // Only append non-null and non-undefined values
                        queryParams.append(key, value);
                    }
                }
            }
            return queryParams.toString();
        },
        isObject(value) {
            return (
                typeof value === 'object' &&
                value !== null &&
                !Array.isArray(value) &&
                !(value instanceof File)
            );
        },
        avatarComponent({ src = '', alt = 'Default Name' }) {
            return {
                hasError: false,
                src: src,
                alt: alt,
                showImage() {
                    return this.src && !this.hasError;
                },
                onError() {
                    this.hasError = true;
                }
            };
        },
        copyClipboardComponent() {
            return {
                copySuccess: false,
                copyClipboard(input) {
                    navigator.clipboard.writeText(input)
                        .then(() => {
                            this.copySuccess = true;
                            setTimeout(() => this.copySuccess = false, 1000);
                        })
                        .catch(err => {
                            console.error('Failed to copy: ', err);
                        });
                }
            };
        },
        getShareLink(platform, review) {
            let pageUrl = window.location.href;
            if (review.socials?.copylink) {
                pageUrl = review.socials.copylink;
            } else if (review.socials?.facebook) {
                try {
                    const urlObj = new URL(review.socials.facebook);
                    pageUrl = urlObj.searchParams.get('u') || pageUrl;
                } catch (e) {}
            }

            let text = '';
            if (review.title) text += review.title + '\n';
            if (review.feedback) text += review.feedback + '\n';
            if (review.attachments && review.attachments.length > 0) {
                text += '\nMedia:\n';
                review.attachments.forEach(img => {
                    text += img + '\n';
                });
            }

            const encodedText = encodeURIComponent(text);
            const encodedUrl = encodeURIComponent(pageUrl);

            switch(platform) {
                case 'facebook':
                    return `https://www.facebook.com/sharer/sharer.php?u=${encodedUrl}&quote=${encodedText}`;
                case 'twitter':
                case 'x':
                    return `https://twitter.com/intent/tweet?text=${encodedText}&url=${encodedUrl}`;
                case 'linkedin':
                    return `https://www.linkedin.com/shareArticle?mini=true&url=${encodedUrl}&title=${encodeURIComponent(review.title || 'Review')}&summary=${encodedText}`;
                case 'reddit':
                    return `https://www.reddit.com/submit?url=${encodedUrl}&title=${encodedText}`;
                case 'copylink':
                    return `${pageUrl}\n\n${text}`;
                default:
                    return pageUrl;
            }
        },
        reviewHelpInfoComponent() {
            return {
                async likeDislikeHandler({ preference, uid, review }) {
                    if (!this.isRvxUserLoggedIn) {
                        this.errorToastMessage = 'Please login first';
                        this.showErrorToastMessage = true
                        setTimeout(() => this.showErrorToastMessage = false, 3000);
                        return;
                    }

                    // Save original state for possible rollback
                    const originalLikes = review.likes;
                    const originalDislikes = review.dislikes;
                    const originalPreference = review.preference ? { ...review.preference } : null;

                    const prevPreference = review.preference?.preference;

                    // Optimistic update
                    if (prevPreference === preference) {
                        // Toggle off
                        if (preference === 1) review.likes--;
                        if (preference === 2) review.dislikes--;
                        review.preference = null;
                    } else {
                        // Change preference
                        if (prevPreference === 1) review.likes--;
                        if (prevPreference === 2) review.dislikes--;

                        if (preference === 1) review.likes++;
                        if (preference === 2) review.dislikes++;

                        review.preference = { preference };
                    }

                    const payload = {
                        preference,
                    };
                    try {
                        const res = await fetch(`${this.rvxAttributes.baseRestUrl}/reviews/${uid}/preference`, {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                            },
                            body: JSON.stringify(payload)
                        });

                        if (!res.ok) {
                            throw new Error('API request failed');
                        }
                    } catch (error) {
                        console.log('error =======', error);
                        // Rollback on error
                        review.likes = originalLikes;
                        review.dislikes = originalDislikes;
                        review.preference = originalPreference;

                        this.errorToastMessage = 'Something went wrong. Please try again later.';
                        this.showErrorToastMessage = true;
                        setTimeout(() => this.showErrorToastMessage = false, 3000);
                    }
                }
            }
        },
        generateFormData({ objectData, fileKey }) {
            const formData = new FormData();
            const appendFormData = (key, value) => {
                if (value instanceof File && fileKey) {
                    formData.append(fileKey, value);
                } else if (value instanceof File) {
                    formData.append(key, value);
                } else if (this.isObject(value)) {
                    for (const subKey in value) {
                        if (Object.prototype.hasOwnProperty.call(value, subKey)) {
                            appendFormData(`${key}[${subKey}]`, value[subKey]);
                        }
                    }
                } else if (Array.isArray(value)) {
                    value.forEach((item, index) => {
                        if (item instanceof File) {
                            const fileArrayKey = fileKey
                                ? `${fileKey}[${index}]`
                                : `${key}[${index}]`;
                            formData.append(fileArrayKey, item);
                        } else if (this.isObject(item)) {
                            for (const subKey in item) {
                                if (Object.prototype.hasOwnProperty.call(item, subKey)) {
                                    appendFormData(`${key}[${index}][${subKey}]`, item[subKey]);
                                }
                            }
                        } else {
                            formData.append(`${key}[${index}]`, item);
                        }
                    });
                } else {
                    formData.append(key, value);
                }
            };

            for (const key in objectData) {
                if (Object.prototype.hasOwnProperty.call(objectData, key)) {
                    const value = objectData[key];
                    appendFormData(key, value);
                }
            }

            return formData;
        },

        async initialize(data) {
            const parseAttData = JSON.parse(data.data)
            const parseFormLabels = JSON.parse(data.formLevelData)
            const concatValue = {
                ...parseAttData,
                formLevelData: {
                    ...parseFormLabels
                }
            }
            this.rvxAttributesDataSetHandler(concatValue)
            try {
                await this.fetchReviewsSettings();
                if (this.rvxAttributes?.product?.id) {
                    await this.fetchReviewsAggregation({ productId: this.rvxAttributes?.product?.id });
                    this.storeFrontReviewQuery = {
                        ...this.storeFrontReviewQuery,
                        per_page: this.reviewSettingsData?.data?.setting?.review_settings?.reviews?.per_page_reviews || 10
                    };
                    await this.fetchReviews({ productId: this.rvxAttributes?.product?.id, query: this.storeFrontReviewQuery });
                }
            } catch (error) {
                console.error('Error during initialization:', error);
            }
        },

        async initializeReviewsListShortcode(data) {
            const parseAttData = JSON.parse(data.data)
            const parseFormLabels = JSON.parse(data.formLevelData)
            const parseAttributes = JSON.parse(data.attributes)
            const concatValue = {
                ...parseAttData,
                formLevelData: {
                    ...parseFormLabels
                }
            }
            this.rvxAttributesDataSetHandler(concatValue)
            try {
                await this.fetchReviewsSettings();
                if (this.rvxAttributes?.product?.id && (parseAttributes?.graph == 'on' || parseAttributes?.form == 'on')) {
                    await this.fetchReviewsAggregation({ productId: this.rvxAttributes?.product?.id });
                }
                if (this.rvxAttributes?.product?.id && parseAttributes?.list == 'on') {
                    this.storeFrontReviewListShortcodeQuery = {
                        ...this.storeFrontReviewListShortcodeQuery,
                        per_page: parseAttributes?.per_page || 10
                    };
                    await this.fetchReviewsListShortcode({ productId: this.rvxAttributes?.product?.id, query: this.storeFrontReviewListShortcodeQuery });
                }
            } catch (error) {
                console.error('Error during initialization:', error);
            }
        },

        async initializeMyAccountReviewForm(data) {
            // const parseData = JSON.parse(data.data)
            // console.log('init 2')
            const parseAttData = JSON.parse(data.data)
            const parseFormLabels = JSON.parse(data?.formLevelData)
            // console.log('parseAttData', parseAttData)
            // console.log('parseFormLabels', parseFormLabels)
            const concatValue = {
                ...parseAttData,
                formLevelData: {
                    ...parseFormLabels
                }
            }
            // console.log('concatValue', concatValue)
            this.rvxAttributesDataSetHandler(concatValue)
            this.isMyAccountForm = true;
            // this.rvxAttributesDataSetHandler(parseData)
            try {
                await this.fetchReviewsSettings();
            } catch (error) {
                console.error('Error during initialization:', error);
            }
        },
        async initializeMyAccountReviewFormOnProductChange(productId) {
            try {
                // console.log('init 3')
                await this.fetchReviewsAggregation({ productId: productId });
            } catch (error) {
                console.error('Error during initialization:', error);
            }
        },
        async initializeReviewGraphShortCodes(data) {
            const parseData = JSON.parse(data.data)
            this.rvxAttributesDataSetHandler(parseData)
            // console.log('init 4')
            try {
                await this.fetchReviewsSettings();
                await this.fetchReviewsAggregation({ productId: parseData.product.id });
            } catch (error) {
                console.error('Error during initialization:', error);
            }
        },

        // //////////////////////////
        // async initializeReviewListShortCodes(data) {
        //     const parseData = JSON.parse(data.data)
        //     this.rvxAttributesDataSetHandler(parseData)
        //     try {
        //         // console.log('init 5')
        //         await this.fetchReviewsSettings();
        //         await this.fetchReviewListShortCodes(parseData.ids);
        //     } catch (error) {
        //         console.error('Error during initialization:', error);
        //     }
        // },
        // ///////////////////////////

        async initializeAllReviewListShortCodes(data) {
            const parseData = JSON.parse(data.data)
            this.storeFrontAllReviewParams = parseData.params
            this.rvxAttributesDataSetHandler(parseData)
            try {
                await this.fetchReviewsSettings();
                await this.fetchAllReviewListShortCodes(parseData);
            } catch (error) {
                console.error('Error during initialization:', error);
            }
        },
        async initializeReviewWithReviewIdsShortCodes(data) {
            const parseData = JSON.parse(data.data)
            this.rvxAttributesDataSetHandler(parseData)
            try {
                // console.log('init 6')
                await this.fetchReviewsSettings();
                await this.fetchReviewListWithIdsShortCodes(parseData.ids);
            } catch (error) {
                console.error('Error during initialization:', error);
            }
        },
        async initializeReviewStatsShortCodes(data) {
            const parseData = JSON.parse(data.data)
            this.rvxAttributesDataSetHandler(parseData)
            try {
                // console.log('init 7')
                await this.fetchReviewsSettings();
                await this.fetchReviewsAggregation({ productId: parseData.product.id });
            } catch (error) {
                console.error('Error during initialization:', error);
            }
        },
        async initializeReviewSummaryShortCodes(data) {
            const parseData = JSON.parse(data.data)
            this.rvxAttributesDataSetHandler(parseData)
            try {
                // console.log('init 8')
                await this.fetchReviewsSettings();
                await this.fetchReviewsAggregation({ productId: parseData.product.id });
            } catch (error) {
                console.error('Error during initialization:', error);
            }
        },
    }
}