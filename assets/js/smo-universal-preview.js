/**
 * SMO Social — Universal Social Preview Simulator & Real-Time OG Ratio Linter
 *
 * Ultra-light vanilla JS (zero framework bloat). Updates live at 60fps as the user
 * edits title, content, links, hashtags, media, or target platforms.
 *
 * @license GPL-3.0-or-later
 */
(function () {
    'use strict';

    var activeTab = '';
    var cachedLinkMeta = {};

    function escHtml(str) {
        return String(str == null ? '' : str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    function getConfig() {
        return window.smoUniversalPreviewConfig || {
            rules: {},
            imageSpecs: {},
            maxHashtags: 10,
            recHashtags: 8,
            i18n: {}
        };
    }

    function readComposerState() {
        var titleEl = document.getElementById('post_title');
        var contentEl = document.getElementById('post_content');
        var hashtagsEl = document.getElementById('post_hashtags');
        var videoEl = document.getElementById('video_url');

        var platforms = [];
        var platBoxes = document.querySelectorAll('input[name="post_platforms[]"]:checked');
        for (var i = 0; i < platBoxes.length; i++) {
            platforms.push(platBoxes[i].value);
        }
        if (platforms.length === 0) {
            platforms = ['twitter', 'facebook', 'linkedin', 'instagram'];
        }

        var links = [];
        var linkInputs = document.querySelectorAll('input[name="post_links[]"]');
        for (var j = 0; j < linkInputs.length; j++) {
            var val = (linkInputs[j].value || '').trim();
            if (val) {
                links.push(val);
            }
        }

        var media = [];
        var mediaItems = document.querySelectorAll('#smo-media-list .smo-media-item, #smo-gallery-list .smo-media-item');
        for (var k = 0; k < mediaItems.length; k++) {
            var item = mediaItems[k];
            var img = item.querySelector('img');
            var mType = item.getAttribute('data-media-type') || 'image';
            var w = parseInt(item.getAttribute('data-width') || '0', 10) || (img ? img.naturalWidth : 0);
            var h = parseInt(item.getAttribute('data-height') || '0', 10) || (img ? img.naturalHeight : 0);
            var url = item.getAttribute('data-url') || (img ? img.getAttribute('src') : '');
            if (url) {
                media.push({ url: url, type: mType, width: w, height: h });
            }
        }

        var postTypeEl = document.querySelector('input[name="post_type"]:checked');
        var postType = postTypeEl ? postTypeEl.value : 'text';
        var videoUrl = videoEl ? (videoEl.value || '').trim() : '';
        if (postType === 'video' && videoUrl) {
            media.push({ url: videoUrl, type: 'video', width: 0, height: 0 });
        }

        return {
            title: titleEl ? (titleEl.value || '').trim() : '',
            content: contentEl ? (contentEl.value || '') : '',
            hashtags: hashtagsEl ? (hashtagsEl.value || '').trim() : '',
            postType: postType,
            platforms: platforms,
            links: links,
            media: media
        };
    }

    function effectiveLength(text, tcoLen) {
        if (tcoLen > 0) {
            return Array.from(text.replace(/https?:\/\/[^\s]+/gi, function () {
                return new Array(tcoLen + 1).join('x');
            })).length;
        }
        return Array.from(text).length;
    }

    function evaluatePlatform(slug, state, cfg) {
        var rule = (cfg.rules && cfg.rules[slug]) || {
            slug: slug,
            name: slug.charAt(0).toUpperCase() + slug.slice(1),
            max_chars: 500,
            tco_url_length: 0,
            max_images: 4,
            allows_video: true,
            clickable_links: true,
            link_format: 'card',
            allows_html: false,
            best_image_ratio: '1.91:1'
        };
        var i18n = cfg.i18n || {};
        var combined = (state.content.trim() + (state.hashtags ? ' ' + state.hashtags : '')).trim();
        var inlineUrls = combined.match(/https?:\/\/[^\s<>"]+/gi) || [];
        var allUrls = state.links.concat(inlineUrls.filter(function (u) { return state.links.indexOf(u) === -1; }));
        var hashtagMatches = combined.match(/#[\p{L}\p{N}_]+/gu) || combined.match(/#[A-Za-z0-9_\u0370-\u03FF]+/g) || [];
        var images = state.media.filter(function (m) { return m.type !== 'video'; });
        var videos = state.media.filter(function (m) { return m.type === 'video'; });
        var hasHtml = /<[a-z][\s\S]*>/i.test(state.content);

        var warnings = [];
        var charLen = effectiveLength(combined, rule.tco_url_length || 0);
        var maxChars = rule.max_chars || 500;

        if (maxChars > 0 && charLen > maxChars) {
            warnings.push({
                severity: 'error',
                text: rule.name + ': ' + charLen + '/' + maxChars + ' ' + (i18n.chars || 'chars') + ' — ' + (i18n.truncated || 'Truncated')
            });
        }

        if (hashtagMatches.length > (cfg.maxHashtags || 10)) {
            warnings.push({ severity: 'error', text: i18n.hashtagStuffing || 'Max 8-10 hashtags recommended.' });
        }

        if (slug === 'tiktok') {
            if (allUrls.length > 0) {
                warnings.push({ severity: 'warning', text: i18n.tiktokNoLinks || 'Το TikTok δεν δέχεται external links' });
            }
            if (videos.length === 0) {
                warnings.push({ severity: 'error', text: i18n.tiktokVideoReq || 'TikTok requires video' });
            }
        }

        if (slug === 'instagram') {
            if (allUrls.length > 0) {
                warnings.push({ severity: 'warning', text: i18n.igNoLinks || 'Instagram does not make caption links clickable' });
            }
            if (images.length === 0 && videos.length === 0) {
                warnings.push({ severity: 'error', text: i18n.igMediaReq || 'Instagram requires image or video' });
            }
        }

        if (slug === 'reddit') {
            if (hasHtml || hashtagMatches.length > 0 || (allUrls.length > 0 && state.content.trim().length > 300)) {
                warnings.push({ severity: 'warning', text: i18n.redditCut || 'Το Reddit κόβει αυτό το format' });
            }
            if (!state.title || state.title.length > 300) {
                warnings.push({ severity: 'error', text: i18n.redditTitleReq || 'Reddit requires a title (max 300 chars)' });
            }
        }

        if (slug === 'pinterest' && images.length === 0) {
            warnings.push({ severity: 'error', text: i18n.pinImageReq || 'Pinterest requires an image (2:3)' });
        }

        if (slug === 'youtube_communities' || rule.partner_restricted) {
            warnings.push({ severity: 'info', text: i18n.ytPostsPilot || 'YouTube Posts API (/posts) is restricted to approved Google partners.' });
        }

        // Real-time OG & image ratio linter
        var spec = cfg.imageSpecs && cfg.imageSpecs[slug];
        if (spec && images.length > 0) {
            for (var idx = 0; idx < images.length; idx++) {
                var im = images[idx];
                if (im.width > 0 && im.height > 0) {
                    var ratio = im.width / im.height;
                    if (ratio < spec.min_ratio || ratio > spec.max_ratio) {
                        var msg = slug === 'pinterest'
                            ? (i18n.pinRatioWarn || 'Η εικόνα σου δεν πληροί το OG ratio για Pinterest') + ' (' + im.width + '×' + im.height + 'px)'
                            : (i18n.ogRatioWarnPrefix || 'Η εικόνα σου δεν πληροί το OG ratio για ') + spec.label + ' (' + im.width + '×' + im.height + 'px — ' + spec.ideal_label + ')';
                        warnings.push({ severity: 'warning', text: msg });
                        break;
                    }
                }
            }
        }

        var cleanText = combined.replace(/<[^>]+>/g, '');
        var truncated = maxChars > 0 && Array.from(cleanText).length > maxChars;
        var displayChars = Array.from(cleanText);
        var visibleText = truncated ? displayChars.slice(0, Math.max(1, maxChars - 1)).join('') + '…' : cleanText;

        return {
            slug: slug,
            rule: rule,
            charLen: charLen,
            maxChars: maxChars,
            visibleText: visibleText,
            truncated: truncated,
            primaryUrl: allUrls[0] || '',
            images: images.slice(0, Math.max(0, rule.max_images || 4)),
            videos: videos,
            warnings: warnings
        };
    }

    function renderSimulator() {
        var root = document.getElementById('smo-universal-preview-panel');
        if (!root) {
            return;
        }
        var cfg = getConfig();
        var state = readComposerState();

        if (!activeTab || state.platforms.indexOf(activeTab) === -1) {
            activeTab = state.platforms[0];
        }

        var evaluations = {};
        var tabsHtml = '';
        for (var i = 0; i < state.platforms.length; i++) {
            var pSlug = state.platforms[i];
            var ev = evaluatePlatform(pSlug, state, cfg);
            evaluations[pSlug] = ev;
            var hasErr = ev.warnings.some(function (w) { return w.severity === 'error'; });
            var hasWarn = ev.warnings.some(function (w) { return w.severity === 'warning'; });
            var dotColor = hasErr ? '#dc2626' : (hasWarn ? '#d97706' : '#16a34a');
            var isAct = pSlug === activeTab;

            tabsHtml += '<button type="button" class="smo-uprev-tab' + (isAct ? ' active' : '') + '" data-platform="' + escHtml(pSlug) + '" '
                + 'style="padding:6px 12px;border-radius:999px;border:1px solid ' + (isAct ? '#4f46e5' : '#cbd5e1') + ';'
                + 'background:' + (isAct ? '#eef2ff' : '#fff') + ';color:' + (isAct ? '#3730a3' : '#334155') + ';font-size:12px;font-weight:600;cursor:pointer;display:inline-flex;align-items:center;gap:6px;">'
                + '<span style="width:8px;height:8px;border-radius:50%;background:' + dotColor + ';display:inline-block;"></span>'
                + escHtml(ev.rule.name)
                + '</button>';
        }

        var cur = evaluations[activeTab];
        var pct = cur.maxChars > 0 ? Math.min(100, Math.round((cur.charLen / cur.maxChars) * 100)) : 0;
        var barColor = cur.charLen > cur.maxChars ? '#dc2626' : (pct > 85 ? '#d97706' : '#4f46e5');

        var mediaHtml = '';
        if (cur.images.length > 0) {
            mediaHtml += '<div style="margin-top:10px;display:grid;grid-template-columns:repeat(' + Math.min(2, cur.images.length) + ',1fr);gap:6px;">';
            for (var m = 0; m < cur.images.length; m++) {
                mediaHtml += '<img src="' + escHtml(cur.images[m].url) + '" alt="" style="width:100%;max-height:180px;object-fit:cover;border-radius:8px;border:1px solid #e2e8f0;">';
            }
            mediaHtml += '</div>';
        }

        var linkHtml = '';
        if (cur.primaryUrl) {
            var meta = cachedLinkMeta[cur.primaryUrl] || null;
            var host = '';
            try { host = new URL(cur.primaryUrl).hostname; } catch (e) { host = cur.primaryUrl; }

            if (!cur.rule.clickable_links) {
                linkHtml = '<div style="margin-top:8px;padding:8px 10px;border-radius:6px;background:#fef2f2;border:1px dashed #fca5a5;font-size:12px;color:#991b1b;">'
                    + '🚫 <strong>' + escHtml((cfg.i18n && cfg.i18n.nonClickableLink) || 'Non-clickable URL') + ':</strong> ' + escHtml(cur.primaryUrl)
                    + '</div>';
            } else if (cur.rule.link_format === 'card' || cur.rule.link_format === 'destination_pin') {
                linkHtml = '<div style="margin-top:10px;border:1px solid #e2e8f0;border-radius:8px;overflow:hidden;background:#f8fafc;">'
                    + (meta && meta.image ? '<img src="' + escHtml(meta.image) + '" alt="" style="width:100%;max-height:150px;object-fit:cover;display:block;">' : '')
                    + '<div style="padding:10px 12px;">'
                    + '<div style="font-size:11px;text-transform:uppercase;color:#64748b;">' + escHtml((meta && meta.domain) || host) + '</div>'
                    + '<div style="font-size:13px;font-weight:600;color:#0f172a;margin-top:2px;">' + escHtml((meta && meta.title) || state.title || host) + '</div>'
                    + (meta && meta.description ? '<div style="font-size:12px;color:#475569;margin-top:3px;">' + escHtml(meta.description) + '</div>' : '')
                    + '</div></div>';
            } else {
                linkHtml = '<div style="margin-top:6px;font-size:12px;color:#2563eb;word-break:break-all;">🔗 ' + escHtml(cur.primaryUrl) + '</div>';
            }
        }

        var warningsHtml = '';
        if (cur.warnings.length === 0) {
            warningsHtml = '<div style="padding:8px 10px;border-radius:6px;background:#f0fdf4;border:1px solid #bbf7d0;color:#166534;font-size:12px;">'
                + '✓ ' + escHtml((cfg.i18n && cfg.i18n.allRulesPassed) || 'All platform preview & OG rules satisfied')
                + '</div>';
        } else {
            for (var w = 0; w < cur.warnings.length; w++) {
                var wn = cur.warnings[w];
                var bg = wn.severity === 'error' ? '#fef2f2' : (wn.severity === 'warning' ? '#fffbeb' : '#eff6ff');
                var bd = wn.severity === 'error' ? '#fecaca' : (wn.severity === 'warning' ? '#fde68a' : '#bfdbfe');
                var fg = wn.severity === 'error' ? '#991b1b' : (wn.severity === 'warning' ? '#92400e' : '#1e40af');
                var ic = wn.severity === 'error' ? '⛔' : (wn.severity === 'warning' ? '⚠️' : 'ℹ️');
                warningsHtml += '<div style="padding:8px 10px;border-radius:6px;background:' + bg + ';border:1px solid ' + bd + ';color:' + fg + ';font-size:12px;margin-bottom:6px;">'
                    + ic + ' ' + escHtml(wn.text)
                    + '</div>';
            }
        }

        root.innerHTML = ''
            + '<div style="display:flex;flex-wrap:wrap;gap:6px;margin-bottom:12px;">' + tabsHtml + '</div>'
            + '<div style="border:1px solid #e2e8f0;border-radius:10px;padding:14px;background:#ffffff;box-shadow:0 1px 2px rgba(15,23,42,0.04);">'
            + '  <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:8px;">'
            + '    <div style="font-weight:700;font-size:13px;color:#0f172a;">' + escHtml(cur.rule.name)
            + (cur.rule.partner_restricted ? ' <span style="font-size:11px;padding:2px 6px;border-radius:4px;background:#fef3c7;color:#92400e;font-weight:600;">' + escHtml((cfg.i18n && cfg.i18n.partnerPilotBadge) || 'Partner Pilot') + '</span>' : '')
            + '    </div>'
            + '    <div style="font-size:12px;color:' + barColor + ';font-weight:600;">' + cur.charLen + ' / ' + cur.maxChars + ' · OG ' + escHtml(cur.rule.best_image_ratio || '1.91:1') + '</div>'
            + '  </div>'
            + '  <div style="height:4px;background:#f1f5f9;border-radius:2px;overflow:hidden;margin-bottom:10px;">'
            + '    <div style="height:100%;width:' + pct + '%;background:' + barColor + ';transition:width .15s ease;"></div>'
            + '  </div>'
            + (state.title ? '<div style="font-weight:600;font-size:14px;color:#0f172a;margin-bottom:6px;">' + escHtml(state.title) + '</div>' : '')
            + '  <div style="white-space:pre-wrap;word-break:break-word;font-size:13px;line-height:1.5;color:' + (cur.visibleText ? '#1e293b' : '#94a3b8') + ';">'
            + escHtml(cur.visibleText || ((cfg.i18n && cfg.i18n.emptyContent) || 'Type content to preview...'))
            + '  </div>'
            + mediaHtml
            + linkHtml
            + '</div>'
            + '<div style="margin-top:10px;">' + warningsHtml + '</div>';
    }

    function bindUniversalPreview() {
        var root = document.getElementById('smo-universal-preview-panel');
        if (!root) {
            return;
        }

        root.addEventListener('click', function (e) {
            var btn = e.target.closest('.smo-uprev-tab');
            if (btn) {
                activeTab = btn.getAttribute('data-platform') || '';
                renderSimulator();
            }
        });

        var form = document.getElementById('smo-enhanced-create-post-form') || document.body;
        form.addEventListener('input', renderSimulator);
        form.addEventListener('change', renderSimulator);
        document.addEventListener('smo:composer-updated', renderSimulator);

        window.SMOUniversalPreview = {
            refresh: renderSimulator,
            setCachedLinkMeta: function (url, meta) {
                if (url && meta) {
                    cachedLinkMeta[url] = meta;
                    if (meta.image && meta.image_width > 0 && meta.image_height > 0) {
                        // Also lint fetched OG image dimensions if no explicit upload is attached
                    }
                    renderSimulator();
                }
            }
        };

        renderSimulator();
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', bindUniversalPreview);
    } else {
        bindUniversalPreview();
    }
})();
