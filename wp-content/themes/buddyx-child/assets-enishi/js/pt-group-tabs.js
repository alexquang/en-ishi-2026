(function () {
  'use strict';

  if (!document.body || !document.body.classList.contains('groups') || !document.body.classList.contains('single-item')) {
    return;
  }

  function detachGroupStickySidebar() {
    if (window.jQuery) {
      window.jQuery('.site-wrapper.group-home .sticky-sidebar').trigger('sticky_kit:detach');
    }
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', detachGroupStickySidebar);
  } else {
    detachGroupStickySidebar();
  }
  window.addEventListener('load', detachGroupStickySidebar);

  var activeController = null;
  var TAB_CACHE_TTL_MS = 60000;
  var tabCache = new Map();
  var pendingFetches = new Map();
  var idlePrefetchStarted = false;

  function normalizeUrl(url) {
    try {
      var u = new URL(url, window.location.origin);
      return u.origin + u.pathname.replace(/\/+$/, '') + '/' + u.search;
    } catch (e) {
      return url;
    }
  }

  function isPrefetchableUrl(url) {
    if (!url) {
      return false;
    }
    var lower = String(url).toLowerCase();
    // Never prefetch destructive or action-triggering URLs
    if (
      lower.indexOf('/delete-group') !== -1 ||
      lower.indexOf('action=') !== -1 ||
      lower.indexOf('_wpnonce=') !== -1 ||
      lower.indexOf('logout') !== -1
    ) {
      return false;
    }
    return true;
  }

  function getCachedTabHtml(normUrl) {
    var entry = tabCache.get(normUrl);
    if (!entry) {
      return null;
    }
    if (Date.now() - entry.ts > TAB_CACHE_TTL_MS) {
      tabCache.delete(normUrl);
      return null;
    }
    return entry.html;
  }

  function clearTabCache() {
    tabCache.clear();
  }

  function fetchTabHtml(url, isPrefetch) {
    var normUrl = normalizeUrl(url);
    var cached = getCachedTabHtml(normUrl);
    if (cached) {
      return Promise.resolve(cached);
    }

    if (pendingFetches.has(normUrl)) {
      return pendingFetches.get(normUrl);
    }

    var reqPromise = fetch(url, {
      method: 'GET',
      credentials: 'same-origin',
      priority: isPrefetch ? 'low' : 'high',
      headers: {
        'X-PT-Group-Tab': '1'
      }
    })
      .then(function (response) {
        if (!response.ok) {
          throw new Error('HTTP ' + response.status);
        }
        return response.text();
      })
      .then(function (html) {
        tabCache.set(normUrl, { html: html, ts: Date.now() });
        return html;
      })
      .finally(function () {
        pendingFetches.delete(normUrl);
      });

    pendingFetches.set(normUrl, reqPromise);
    return reqPromise;
  }

  function prefetchTab(url) {
    if (!isPrefetchableUrl(url)) {
      return Promise.resolve();
    }
    var normUrl = normalizeUrl(url);
    if (normUrl === normalizeUrl(window.location.href)) {
      return Promise.resolve();
    }
    if (getCachedTabHtml(normUrl) || pendingFetches.has(normUrl)) {
      return Promise.resolve();
    }
    return fetchTabHtml(url, true).catch(function () {});
  }

  function scheduleIdlePrefetch() {
    if (idlePrefetchStarted) {
      return;
    }
    idlePrefetchStarted = true;

    var run = function () {
      var links = Array.prototype.slice.call(
        document.querySelectorAll('#object-nav #group-primary-nav a[href]')
      );
      var urls = [];
      var currentNorm = normalizeUrl(window.location.href);
      links.forEach(function (a) {
        try {
          var u = new URL(a.href, window.location.origin);
          if (u.origin === window.location.origin && isPrefetchableUrl(u.href)) {
            var norm = normalizeUrl(u.href);
            if (norm !== currentNorm && urls.indexOf(u.href) === -1) {
              urls.push(u.href);
            }
          }
        } catch (e) {}
      });

      // Prefetch sibling primary tabs sequentially in background so server is not overloaded
      urls.reduce(function (chain, nextUrl) {
        return chain.then(function () {
          return prefetchTab(nextUrl);
        });
      }, Promise.resolve());
    };

    if (typeof window.requestIdleCallback === 'function') {
      window.requestIdleCallback(run, { timeout: 1500 });
    } else {
      setTimeout(run, 600);
    }
  }

  function setOptimisticActiveLink(clickedLink) {
    if (!clickedLink) {
      return;
    }
    var parentList = clickedLink.closest('ul');
    var parentLi = clickedLink.closest('li');
    if (parentList && parentLi) {
      parentList.querySelectorAll(':scope > li').forEach(function (li) {
        li.classList.remove('current', 'selected');
      });
      parentLi.classList.add('current', 'selected');
    }
  }

  function setActiveNavByDoc(doc, targetUrl) {
    var currentNav = document.querySelector('#object-nav #group-primary-nav');
    var fetchedNav = doc.querySelector('#object-nav #group-primary-nav');
    if (currentNav && fetchedNav) {
      currentNav.innerHTML = fetchedNav.innerHTML;
      return;
    }

    if (!currentNav) {
      return;
    }

    var normTarget = normalizeUrl(targetUrl);
    var items = currentNav.querySelectorAll('li');
    items.forEach(function (li) {
      li.classList.remove('current', 'selected');
      var link = li.querySelector('a');
      if (link && normalizeUrl(link.href) === normTarget) {
        li.classList.add('current', 'selected');
      }
    });
  }

  function syncStylesheets(doc) {
    var existingHrefs = new Set();
    document.querySelectorAll('link[rel="stylesheet"][href]').forEach(function (link) {
      existingHrefs.add(link.getAttribute('href').split('?')[0]);
    });

    var promises = [];
    doc.querySelectorAll('link[rel="stylesheet"][href]').forEach(function (link) {
      var rawHref = link.getAttribute('href');
      var baseHref = rawHref.split('?')[0];
      if (!existingHrefs.has(baseHref)) {
        existingHrefs.add(baseHref);
        var clone = document.createElement('link');
        clone.rel = 'stylesheet';
        clone.href = rawHref;
        if (link.id) {
          clone.id = link.id;
        }
        promises.push(
          new Promise(function (resolve) {
            clone.onload = resolve;
            clone.onerror = resolve;
            document.head.appendChild(clone);
          })
        );
      }
    });
    return Promise.all(promises);
  }

  function syncNewScripts(doc) {
    var existingSrcs = new Set();
    document.querySelectorAll('script[src]').forEach(function (s) {
      existingSrcs.add(s.getAttribute('src').split('?')[0]);
    });

    var scriptsToLoad = [];
    doc.querySelectorAll('script').forEach(function (s) {
      if (s.closest('#item-body')) {
        return; // Handled separately after #item-body DOM replacement
      }

      var src = s.getAttribute('src');
      if (src) {
        var baseSrc = src.split('?')[0];
        if (!existingSrcs.has(baseSrc)) {
          existingSrcs.add(baseSrc);
          scriptsToLoad.push({ type: 'src', src: src, id: s.id || '' });
        }
        return;
      }

      // Sync BuddyPress / WordPress localized data scripts if not already present (e.g. group_invites, bp-plupload, bp-avatar)
      var id = s.id || '';
      if (id === 'bp-nouveau-js-extra' && window.BP_Nouveau && !window.BP_Nouveau.activity && s.textContent) {
        var match = s.textContent.match(/var\s+BP_Nouveau\s*=\s*(\{[\s\S]*?\});/);
        if (match && match[1]) {
          try {
            var parsedBp = JSON.parse(match[1]);
            if (parsedBp && parsedBp.activity) {
              window.BP_Nouveau.activity = parsedBp.activity;
            }
          } catch (e) {}
        }
      }
      if (id && (id === 'bp-plupload-js-extra' || id === 'bp-avatar-js-extra' || id === 'bp-cover-image-js-extra')) {
        if (s.textContent.trim()) {
          var prevExtra = document.getElementById(id);
          if (prevExtra && prevExtra.parentNode) {
            prevExtra.parentNode.removeChild(prevExtra);
          }
          scriptsToLoad.push({ type: 'inline', text: s.textContent, id: id });
        }
        return;
      }
      if (id && (id.indexOf('bp-') !== -1 || id.indexOf('plupload') !== -1 || id.indexOf('invite') !== -1 || id.indexOf('meet') !== -1)) {
        if (!document.getElementById(id) && s.textContent.trim()) {
          scriptsToLoad.push({ type: 'inline', text: s.textContent, id: id });
        }
      }
    });

    return scriptsToLoad.reduce(function (chain, item) {
      return chain.then(function () {
        return new Promise(function (resolve) {
          var el = document.createElement('script');
          if (item.id) {
            el.id = item.id;
          }
          if (item.type === 'src') {
            el.src = item.src;
            el.async = false;
            el.onload = resolve;
            el.onerror = resolve;
            document.body.appendChild(el);
          } else {
            el.textContent = item.text;
            document.body.appendChild(el);
            resolve();
          }
        });
      });
    }, Promise.resolve());
  }

  function executeItemBodyScripts(container) {
    var scripts = Array.prototype.slice.call(container.querySelectorAll('script'));
    return scripts.reduce(function (chain, oldScript) {
      return chain.then(function () {
        return new Promise(function (resolve) {
          var newScript = document.createElement('script');
          Array.prototype.slice.call(oldScript.attributes).forEach(function (attr) {
            newScript.setAttribute(attr.name, attr.value);
          });

          if (oldScript.src) {
            newScript.async = false;
            newScript.onload = resolve;
            newScript.onerror = resolve;
            oldScript.parentNode.replaceChild(newScript, oldScript);
          } else {
            newScript.textContent = oldScript.textContent;
            oldScript.parentNode.replaceChild(newScript, oldScript);
            resolve();
          }
        });
      });
    }, Promise.resolve());
  }

  function teardownActiveMeet(container) {
    if (typeof window.ptEndActiveGroupMeeting === 'function') {
      try {
        window.ptEndActiveGroupMeeting();
      } catch (e) {}
    }
    window.dispatchEvent(new CustomEvent('ptGroupTabWillChange'));

    if (container) {
      container.querySelectorAll('video, audio').forEach(function (mediaEl) {
        if (mediaEl.srcObject && typeof mediaEl.srcObject.getTracks === 'function') {
          mediaEl.srcObject.getTracks().forEach(function (track) {
            try {
              track.stop();
            } catch (e) {}
          });
          mediaEl.srcObject = null;
        }
      });
    }
  }

  var currentNavSeq = 0;

  function loadGroupTab(url, pushHistory, clickedLink) {
    var itemBody = document.getElementById('item-body');
    if (!itemBody) {
      window.location.href = url;
      return;
    }

    var navSeq = ++currentNavSeq;
    teardownActiveMeet(itemBody);

    if (clickedLink) {
      setOptimisticActiveLink(clickedLink);
    }

    var normUrl = normalizeUrl(url);
    var isCached = !!getCachedTabHtml(normUrl);
    if (!isCached) {
      itemBody.classList.add('pt-tab-loading');
    }

    fetchTabHtml(url, false)
      .then(function (html) {
        if (navSeq !== currentNavSeq) {
          return;
        }

        var parser = new DOMParser();
        var doc = parser.parseFromString(html, 'text/html');
        var fetchedBody = doc.getElementById('item-body');

        if (!fetchedBody) {
          window.location.href = url;
          return;
        }

        // Start loading any new stylesheets without blocking DOM swap for more than 150ms
        var styleReady = Promise.race([
          syncStylesheets(doc),
          new Promise(function (resolve) { setTimeout(resolve, 150); })
        ]);

        return styleReady
          .then(function () {
            if (navSeq !== currentNavSeq) {
              return;
            }
            // Replace #item-body content and classes
            itemBody.className = fetchedBody.className;
            itemBody.innerHTML = fetchedBody.innerHTML;
            setActiveNavByDoc(doc, url);

            if (doc.title) {
              document.title = doc.title;
            }

            if (pushHistory) {
              window.history.pushState({ ptGroupTabUrl: url }, '', url);
            }

            return syncNewScripts(doc);
          })
          .then(function () {
            if (navSeq !== currentNavSeq) {
              return;
            }
            return executeItemBodyScripts(itemBody);
          })
          .then(function () {
            if (navSeq !== currentNavSeq) {
              return;
            }
            itemBody.classList.remove('pt-tab-loading');

            // Re-initialize BuddyPress What's New Post Form (so Cancel & Post Update work without full page reload)
            var postFormWrap = itemBody.querySelector('#bp-nouveau-activity-form');
            if (
              postFormWrap &&
              window.bp &&
              window.bp.Nouveau &&
              window.bp.Nouveau.Activity &&
              window.bp.Nouveau.Activity.postForm &&
              typeof window.bp.Nouveau.Activity.postForm.postFormView === 'function'
            ) {
              postFormWrap.innerHTML = '';
              window.bp.Nouveau.Activity.postForm.postFormView();
            }

            // Trigger BuddyPress Nouveau AJAX list loader if #item-body contains [data-bp-list] (e.g. Home activity stream)
            var bpList = itemBody.querySelector('[data-bp-list]');
            if (bpList && window.bp && window.bp.Nouveau && typeof window.bp.Nouveau.objectRequest === 'function') {
              var bpObj = bpList.getAttribute('data-bp-list');
              if (bpObj) {
                window.bp.Nouveau.objectRequest({
                  object: bpObj,
                  scope: 'all',
                  filter: '',
                  search_terms: '',
                  extras: {}
                });
              }
            }

            // Re-init BuddyPress Avatar / Cover Image uploader when switching tabs via AJAX
            if (window.bp && typeof window.BP_Uploader !== 'undefined') {
              var hasAvatarUi = itemBody.querySelector('.bp-avatar') && !itemBody.querySelector('.bp-avatar #bp-upload-ui');
              var hasCoverUi = itemBody.querySelector('.bp-cover-image') && !itemBody.querySelector('.bp-cover-image #bp-upload-ui');
              if (hasAvatarUi || hasCoverUi) {
                if (window.bp.Uploader) {
                  if (window.bp.Uploader.filesQueue) {
                    window.bp.Uploader.filesQueue.off(null, null, window.bp.Avatar);
                    window.bp.Uploader.filesQueue.off(null, null, window.bp.CoverImage);
                    window.bp.Uploader.filesQueue.reset([], { silent: true });
                  }
                  if (window.bp.Uploader.filesUploaded) {
                    window.bp.Uploader.filesUploaded.reset([], { silent: true });
                  }
                  if (window.bp.Uploader.filesError) {
                    window.bp.Uploader.filesError.reset([], { silent: true });
                  }
                }
                if (hasAvatarUi && window.bp.Avatar && typeof window.bp.Avatar.start === 'function') {
                  window.bp.Avatar.start();
                }
                if (hasCoverUi && window.bp.CoverImage && typeof window.bp.CoverImage.start === 'function') {
                  window.bp.CoverImage.start();
                }
              }
            }

            // Re-init BuddyPress Nouveau activity/components if present
            if (window.jQuery) {
              window.jQuery(document).trigger('ptGroupTabLoaded', [url]);
            }

            // Smoothly keep nav in view if scrolled down past it
            var nav = document.getElementById('object-nav');
            if (nav) {
              var rect = nav.getBoundingClientRect();
              if (rect.top < 0) {
                nav.scrollIntoView({ behavior: 'smooth', block: 'start' });
              }
            }
          });
      })
      .catch(function (err) {
        if (err && err.name === 'AbortError') {
          return;
        }
        if (navSeq !== currentNavSeq) {
          return;
        }
        itemBody.classList.remove('pt-tab-loading');
        window.location.href = url;
      });
  }

  // Prefetch tab HTML on hover / focus so clicking feels instant
  function handleTabIntent(e) {
    if (!e.target || !e.target.closest) {
      return;
    }
    var link = e.target.closest('#object-nav #group-primary-nav a, #item-body #subnav.bp-subnavs a');
    if (!link) {
      return;
    }
    var href = link.getAttribute('href');
    if (!href || href.charAt(0) === '#') {
      return;
    }
    try {
      var targetUrl = new URL(link.href, window.location.origin);
      if (targetUrl.origin === window.location.origin) {
        prefetchTab(targetUrl.href);
      }
    } catch (err) {}
  }

  document.addEventListener('pointerenter', handleTabIntent, true);
  document.addEventListener('focusin', handleTabIntent, true);

  // Invalidate cached tabs whenever a form inside #item-body is submitted
  document.addEventListener('submit', function (e) {
    if (e.target && e.target.closest && e.target.closest('#item-body')) {
      clearTabCache();
    }
  }, true);

  document.addEventListener('click', function (e) {
    if (e.defaultPrevented || e.button !== 0 || e.ctrlKey || e.metaKey || e.shiftKey || e.altKey) {
      return;
    }

    var link = e.target.closest('#object-nav #group-primary-nav a, #item-body #subnav.bp-subnavs a');
    if (!link) {
      return;
    }

    if (link.target && link.target !== '_self') {
      return;
    }

    var href = link.getAttribute('href');
    if (!href || href.charAt(0) === '#') {
      return;
    }

    var targetUrl;
    try {
      targetUrl = new URL(link.href, window.location.origin);
    } catch (err) {
      return;
    }

    if (targetUrl.origin !== window.location.origin) {
      return;
    }

    if (normalizeUrl(targetUrl.href) === normalizeUrl(window.location.href)) {
      e.preventDefault();
      return;
    }

    e.preventDefault();
    loadGroupTab(targetUrl.href, true, link);
  });

  window.addEventListener('popstate', function () {
    loadGroupTab(window.location.href, false, null);
  });

  // Start background idle prefetch of sibling tabs after initial page load
  if (document.readyState === 'complete') {
    scheduleIdlePrefetch();
  } else {
    window.addEventListener('load', scheduleIdlePrefetch);
  }

  // Live Search, Sort & Pagination for Group Members Tab (System Membership List)
  var memberSearchTimer = null;
  var memberSearchController = null;

  function fetchGroupMembershipList(page) {
    var wrap = document.querySelector('#item-body .pt-system-members-wrap');
    if (!wrap) {
      return;
    }

    var ajaxUrl = wrap.getAttribute('data-ajax-url');
    if (!ajaxUrl) {
      return;
    }

    var searchInput = document.getElementById('pt-group-members-search');
    var orderbySelect = document.getElementById('pt-group-members-orderby');
    var searchVal = searchInput ? searchInput.value.trim() : '';
    var orderbyVal = orderbySelect ? orderbySelect.value : 'newest';
    var mode = wrap.getAttribute('data-mode') || 'members';
    var groupId = wrap.getAttribute('data-group-id') || '0';

    if (memberSearchController) {
      memberSearchController.abort();
    }
    memberSearchController = new AbortController();

    wrap.classList.add('is-searching');

    var params = new URLSearchParams();
    params.append('action', 'pt_group_membership_search');
    params.append('search', searchVal);
    params.append('orderby', orderbyVal);
    params.append('page', String(page || 1));
    params.append('mode', mode);
    params.append('group_id', groupId);

    fetch(ajaxUrl + '?' + params.toString(), {
      method: 'GET',
      credentials: 'same-origin',
      signal: memberSearchController.signal
    })
      .then(function (r) { return r.json(); })
      .then(function (json) {
        if (json && json.success && json.data) {
          wrap.innerHTML = json.data.html || '';
          var badge = document.getElementById('pt-members-total-badge');
          if (badge && typeof json.data.total !== 'undefined') {
            badge.textContent = String(json.data.total);
          }
        }
        wrap.classList.remove('is-searching');
      })
      .catch(function (err) {
        if (err && err.name === 'AbortError') {
          return;
        }
        wrap.classList.remove('is-searching');
      });
  }

  document.addEventListener('input', function (e) {
    if (e.target && e.target.id === 'pt-group-members-search') {
      clearTimeout(memberSearchTimer);
      memberSearchTimer = setTimeout(function () {
        fetchGroupMembershipList(1);
      }, 260);
    }
  });

  document.addEventListener('change', function (e) {
    if (e.target && e.target.id === 'pt-group-members-orderby') {
      fetchGroupMembershipList(1);
    }
  });

  document.addEventListener('click', function (e) {
    var pageBtn = e.target.closest('.pt-members-pagination .pt-page-btn');
    if (pageBtn) {
      var page = parseInt(pageBtn.getAttribute('data-page') || '1', 10);
      fetchGroupMembershipList(page);
      return;
    }

    var friendBtn = e.target.closest('.pt-system-members-wrap .pt-member-actions a.friendship-button');
    if (friendBtn) {
      var btnAction = friendBtn.getAttribute('data-bp-btn-action') || '';
      var isSupported =
        btnAction === 'not_friends' ||
        btnAction === 'pending' ||
        btnAction === 'is_friend' ||
        friendBtn.classList.contains('not_friends') ||
        friendBtn.classList.contains('pending_friend') ||
        friendBtn.classList.contains('is_friend');

      if (!isSupported || friendBtn.classList.contains('awaiting_response_friend')) {
        return;
      }

      var friendWrap = friendBtn.closest('.pt-system-members-wrap');
      var friendAjaxUrl = friendWrap ? friendWrap.getAttribute('data-ajax-url') : '';
      var friendNonce = friendWrap ? friendWrap.getAttribute('data-friend-nonce') : '';
      if (!friendAjaxUrl || !friendNonce) {
        return;
      }

      var card = friendBtn.closest('[data-bp-item-id]');
      var targetUserId = card ? card.getAttribute('data-bp-item-id') : '';
      if (!targetUserId && friendBtn.id && friendBtn.id.indexOf('friend-') === 0) {
        targetUserId = friendBtn.id.slice('friend-'.length);
      }
      if (!targetUserId) {
        return;
      }

      e.preventDefault();
      e.stopPropagation();

      if (friendBtn.dataset.ptBusy === '1') {
        return;
      }
      friendBtn.dataset.ptBusy = '1';
      friendBtn.classList.add('pending', 'loading');
      friendBtn.style.pointerEvents = 'none';
      friendBtn.style.opacity = '0.65';

      var friendBody = new FormData();
      friendBody.append('action', 'pt_group_member_friend_action');
      friendBody.append('nonce', friendNonce);
      friendBody.append('user_id', targetUserId);

      fetch(friendAjaxUrl, {
        method: 'POST',
        credentials: 'same-origin',
        body: friendBody
      })
        .then(function (r) { return r.json(); })
        .then(function (json) {
          if (json && json.success && json.data && json.data.button_html) {
            var btnContainer = friendBtn.closest('.generic-button') ||
              (friendBtn.parentElement && friendBtn.parentElement.classList.contains('friendship-button')
                ? friendBtn.parentElement
                : friendBtn);
            var tmp = document.createElement('div');
            tmp.innerHTML = json.data.button_html.trim();
            var nextEl = tmp.firstElementChild;
            if (nextEl && btnContainer.parentNode) {
              btnContainer.parentNode.replaceChild(nextEl, btnContainer);
              return;
            }
          }
          friendBtn.dataset.ptBusy = '0';
          friendBtn.classList.remove('pending', 'loading');
          friendBtn.style.pointerEvents = '';
          friendBtn.style.opacity = '';
        })
        .catch(function () {
          friendBtn.dataset.ptBusy = '0';
          friendBtn.classList.remove('pending', 'loading');
          friendBtn.style.pointerEvents = '';
          friendBtn.style.opacity = '';
        });
      return;
    }

    var inviteBtn = e.target.closest('.pt-group-invite-btn');
    if (!inviteBtn) {
      return;
    }

    var wrap = inviteBtn.closest('.pt-system-members-wrap');
    var ajaxUrl = wrap ? wrap.getAttribute('data-ajax-url') : '';
    var nonce = wrap ? wrap.getAttribute('data-invite-nonce') : '';
    if (!ajaxUrl || !nonce) {
      return;
    }

    var userId = inviteBtn.getAttribute('data-user-id') || '';
    var groupId = inviteBtn.getAttribute('data-group-id') || '';
    var invAction = inviteBtn.getAttribute('data-invite-action') || 'invite';

    inviteBtn.disabled = true;

    var formData = new FormData();
    formData.append('action', 'pt_toggle_group_invite');
    formData.append('nonce', nonce);
    formData.append('user_id', userId);
    formData.append('group_id', groupId);
    formData.append('invite_action', invAction);

    fetch(ajaxUrl, {
      method: 'POST',
      credentials: 'same-origin',
      body: formData
    })
      .then(function (r) { return r.json(); })
      .then(function (json) {
        inviteBtn.disabled = false;
        if (json && json.success && json.data) {
          if (json.data.invited) {
            inviteBtn.classList.add('is-invited');
            inviteBtn.setAttribute('data-invite-action', 'uninvite');
            inviteBtn.textContent = '✓ Invited';
          } else {
            inviteBtn.classList.remove('is-invited');
            inviteBtn.setAttribute('data-invite-action', 'invite');
            inviteBtn.textContent = '+ Invite';
          }
        }
      })
      .catch(function () {
        inviteBtn.disabled = false;
      });
  });

  // Live Toast Notification for Group Updates
  var groupCfg = window.ptGroupTabsConfig || {};
  var groupId = parseInt(groupCfg.groupId || '0', 10);
  var pollAjaxUrl = groupCfg.ajaxUrl || '';
  var currentUserId = parseInt(groupCfg.currentUserId || '0', 10);
  var groupUrl = groupCfg.groupUrl || '';
  var lastActivityId = 0;

  function ensureToastContainer() {
    var box = document.getElementById('pt-group-toast-container');
    if (!box) {
      box = document.createElement('div');
      box.id = 'pt-group-toast-container';
      box.className = 'pt-group-toast-container';
      document.body.appendChild(box);
    }
    return box;
  }

  function showGroupToast(item) {
    if (!item || !item.message) {
      return;
    }
    var box = ensureToastContainer();
    var toast = document.createElement('div');
    toast.className = 'pt-group-toast';

    var avatarHtml = item.avatar
      ? '<img src="' + item.avatar.replace(/"/g, '&quot;') + '" alt="" class="pt-group-toast-avatar" />'
      : '';

    var msgSpan = document.createElement('span');
    msgSpan.className = 'pt-group-toast-msg';
    msgSpan.textContent = item.message;

    toast.innerHTML = avatarHtml + '<div class="pt-group-toast-body"></div><div class="pt-group-toast-actions"><button type="button" class="pt-group-toast-view">View</button><button type="button" class="pt-group-toast-close" aria-label="Close">&times;</button></div>';
    toast.querySelector('.pt-group-toast-body').appendChild(msgSpan);

    toast.querySelector('.pt-group-toast-view').addEventListener('click', function () {
      toast.remove();
      if (groupUrl) {
        loadGroupTab(groupUrl, true);
      }
    });

    toast.querySelector('.pt-group-toast-close').addEventListener('click', function () {
      toast.remove();
    });

    box.appendChild(toast);
    setTimeout(function () {
      if (toast.parentNode) {
        toast.classList.add('is-leaving');
        setTimeout(function () {
          if (toast.parentNode) {
            toast.remove();
          }
        }, 250);
      }
    }, 7000);
  }

  function pollGroupActivity() {
    if (!groupId || !pollAjaxUrl || document.visibilityState !== 'visible') {
      return;
    }

    var params = new URLSearchParams();
    params.append('action', 'pt_poll_group_activity');
    params.append('group_id', String(groupId));
    params.append('last_id', String(lastActivityId));

    fetch(pollAjaxUrl + '?' + params.toString(), {
      method: 'GET',
      credentials: 'same-origin'
    })
      .then(function (r) { return r.json(); })
      .then(function (json) {
        if (!json || !json.success || !json.data) {
          return;
        }
        var wasInit = lastActivityId === 0;
        if (typeof json.data.last_id === 'number' && json.data.last_id > lastActivityId) {
          lastActivityId = json.data.last_id;
        }
        if (!wasInit && Array.isArray(json.data.items)) {
          json.data.items.forEach(function (item) {
            if (!currentUserId || parseInt(item.user_id, 10) !== currentUserId) {
              showGroupToast(item);
            }
          });
        }
      })
      .catch(function () {});
  }

  if (groupId > 0 && pollAjaxUrl) {
    pollGroupActivity();
    setInterval(pollGroupActivity, 10000);
  }

  // =========================================================================
  // Meet -> Private Meeting: Inline System Members Suggestions & Invites
  // =========================================================================
  window.__ptPrivateMeetDelegated = true;

  var pmSelectedIds = new Set();
  var pmInitialMembers = [];
  var pmCurrentMembers = [];
  var pmVisibleLimit = 5;
  var pmSearchTimer = null;
  var pmSending = false;

  function getPmAjaxUrl() {
    if (pollAjaxUrl) {
      return pollAjaxUrl;
    }
    if (window.args && window.args.ajaxurl) {
      return window.args.ajaxurl;
    }
    return '/wp-admin/admin-ajax.php';
  }

  function foldViText(str) {
    return String(str || '')
      .toLowerCase()
      .normalize('NFD')
      .replace(/[\u0300-\u036f]/g, '')
      .replace(/đ/g, 'd');
  }

  function syncHiddenInviteList() {
    var ul = document.getElementById('meet-invite-list');
    if (!ul) {
      return;
    }
    ul.innerHTML = '';
    pmSelectedIds.forEach(function (uid) {
      var li = document.createElement('li');
      li.id = 'uid-' + uid;
      ul.appendChild(li);
    });
  }

  var pmI18n = Object.assign(
    {
      suggestedMembers: 'Suggested members (%d)',
      noMembersFound: 'No matching members found.',
      invite: 'Invite',
      selected: 'Selected',
      sendInvites: 'Send Invites',
      sendInvitesCount: 'Send Invites (%d)',
      sendingInvites: 'Sending invites...',
      enterRoomName: 'Please enter a room name.',
      invitesSentToast: 'Meeting invitations sent successfully!',
      online: 'Online'
    },
    groupCfg.pmI18n || {}
  );

  function refreshPmButtons() {
    var form = document.getElementById('send-invite-form');
    if (!form || !form.classList.contains('pt-private-meet-form')) {
      return;
    }
    var sendBtn = document.getElementById('sendInviteButton');
    var stopBtn = document.getElementById('stopCall');
    var count = pmSelectedIds.size;

    if (sendBtn && !pmSending) {
      sendBtn.value = count > 0 ? pmI18n.sendInvitesCount.replace('%d', String(count)) : pmI18n.sendInvites;
      if (count > 0) {
        sendBtn.disabled = false;
        sendBtn.classList.remove('submit-disabled');
      } else {
        sendBtn.disabled = true;
        sendBtn.classList.add('submit-disabled');
      }
    }

    if (stopBtn) {
      stopBtn.disabled = false;
      stopBtn.classList.remove('submit-disabled');
    }
  }

  function renderPmSuggestions() {
    var listEl = document.getElementById('pt-member-suggestions-list');
    var countEl = document.getElementById('pt-member-suggestions-count');
    var footerEl = document.getElementById('pt-member-suggestions-footer');
    if (!listEl) {
      return;
    }

    if (countEl) {
      countEl.textContent = pmI18n.suggestedMembers.replace('%d', String(pmCurrentMembers.length));
    }

    listEl.innerHTML = '';

    if (!pmCurrentMembers.length) {
      var emptyLi = document.createElement('li');
      emptyLi.className = 'pt-pm-suggestions-empty';
      emptyLi.textContent = pmI18n.noMembersFound;
      listEl.appendChild(emptyLi);
      if (footerEl) {
        footerEl.style.display = 'none';
      }
      return;
    }

    var slice = pmCurrentMembers.slice(0, pmVisibleLimit);
    slice.forEach(function (item) {
      var uid = String(item.value);
      var isSelected = pmSelectedIds.has(uid);
      var displayName = item.name || item.label || '';

      var li = document.createElement('li');
      li.className = 'pt-pm-suggestion-item';
      li.setAttribute('data-user-id', uid);

      var userWrap = document.createElement('div');
      userWrap.className = 'pt-pm-suggestion-user';

      var avatarWrap = document.createElement('div');
      avatarWrap.className = 'pt-pm-avatar-wrap';

      if (item.avatar) {
        var img = document.createElement('img');
        img.className = 'pt-pm-avatar';
        img.src = item.avatar;
        img.alt = displayName;
        img.loading = 'lazy';
        avatarWrap.appendChild(img);
      } else {
        var fb = document.createElement('span');
        fb.className = 'pt-pm-avatar pt-pm-avatar-fallback';
        fb.textContent = displayName ? displayName.charAt(0).toUpperCase() : '?';
        avatarWrap.appendChild(fb);
      }

      if (item.is_online) {
        var dot = document.createElement('span');
        dot.className = 'pt-pm-online-dot';
        dot.title = pmI18n.online;
        avatarWrap.appendChild(dot);
      }

      var nameSpan = document.createElement('span');
      nameSpan.className = 'pt-pm-member-name';
      nameSpan.textContent = displayName;

      userWrap.appendChild(avatarWrap);
      userWrap.appendChild(nameSpan);

      var btn = document.createElement('button');
      btn.type = 'button';
      btn.className = 'pt-pm-invite-toggle' + (isSelected ? ' is-selected' : '');
      btn.setAttribute('data-user-id', uid);
      btn.innerHTML = isSelected
        ? '<span class="pt-pm-btn-icon">&#10003;</span> ' + pmI18n.selected
        : '<span class="pt-pm-btn-icon">+</span> ' + pmI18n.invite;

      li.appendChild(userWrap);
      li.appendChild(btn);
      listEl.appendChild(li);
    });

    if (footerEl) {
      footerEl.style.display = pmCurrentMembers.length > pmVisibleLimit ? '' : 'none';
    }
  }

  function fetchPmMembersAjax(term) {
    var form = document.getElementById('send-invite-form');
    if (!form) {
      return;
    }
    var inputEl = document.getElementById('send-to-input');
    var nonceEl = document.getElementById('_wpnonce_members_autocomplete');
    var groupInput = document.getElementById('group_id');
    var roomInput = document.getElementById('room');

    if (inputEl) {
      inputEl.classList.add('autocomplete-loading');
    }

    var params = new URLSearchParams();
    params.append('action', 'members_autocomplete');
    params.append('group_id', groupInput ? groupInput.value : String(groupId || 0));
    params.append('_wpnonce', nonceEl ? nonceEl.value : '');
    params.append('term', term || '');
    params.append('room', roomInput ? roomInput.value : '');

    fetch(getPmAjaxUrl(), {
      method: 'POST',
      credentials: 'same-origin',
      headers: {
        'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8'
      },
      body: params.toString()
    })
      .then(function (r) { return r.json(); })
      .then(function (data) {
        if (inputEl) {
          inputEl.classList.remove('autocomplete-loading');
        }
        if (Array.isArray(data)) {
          if (!term) {
            pmInitialMembers = data;
          }
          pmCurrentMembers = data;
          renderPmSuggestions();
        }
      })
      .catch(function () {
        if (inputEl) {
          inputEl.classList.remove('autocomplete-loading');
        }
      });
  }

  function initPrivateMeetForm() {
    var form = document.getElementById('send-invite-form');
    if (!form || !form.classList.contains('pt-private-meet-form')) {
      return;
    }
    if (form.dataset.ptPmReady === '1') {
      refreshPmButtons();
      return;
    }
    form.dataset.ptPmReady = '1';
    pmSelectedIds.clear();
    pmVisibleLimit = 5;
    pmSending = false;

    var jsonScript = document.getElementById('pt-pm-initial-members');
    var parsed = null;
    if (jsonScript && jsonScript.textContent) {
      try {
        parsed = JSON.parse(jsonScript.textContent);
      } catch (e) {
        parsed = null;
      }
    }

    if (Array.isArray(parsed) && parsed.length > 0) {
      pmInitialMembers = parsed;
      pmCurrentMembers = parsed.slice();
      renderPmSuggestions();
    } else {
      fetchPmMembersAjax('');
    }

    refreshPmButtons();
  }

  document.addEventListener('click', function (e) {
    var toggleBtn = e.target.closest('.pt-pm-invite-toggle');
    if (toggleBtn) {
      e.preventDefault();
      var uid = String(toggleBtn.getAttribute('data-user-id') || '');
      if (!uid) {
        return;
      }
      if (pmSelectedIds.has(uid)) {
        pmSelectedIds.delete(uid);
      } else {
        pmSelectedIds.add(uid);
      }
      var isSel = pmSelectedIds.has(uid);
      toggleBtn.classList.toggle('is-selected', isSel);
      toggleBtn.innerHTML = isSel
        ? '<span class="pt-pm-btn-icon">&#10003;</span> ' + pmI18n.selected
        : '<span class="pt-pm-btn-icon">+</span> ' + pmI18n.invite;
      syncHiddenInviteList();
      refreshPmButtons();
      return;
    }

    var moreBtn = e.target.closest('#pt-member-suggestions-more');
    if (moreBtn) {
      e.preventDefault();
      pmVisibleLimit = Math.max(pmCurrentMembers.length, 99999);
      if (pmCurrentMembers.length > 0) {
        renderPmSuggestions();
      } else {
        document.querySelectorAll('#pt-member-suggestions-list .is-collapsed-extra').forEach(function (el) {
          el.style.display = '';
        });
        var footerEl = document.getElementById('pt-member-suggestions-footer');
        if (footerEl) {
          footerEl.style.display = 'none';
        }
      }
      return;
    }

    var cancelBtn = e.target.closest('#send-invite-form.pt-private-meet-form #stopCall');
    if (cancelBtn) {
      e.preventDefault();
      var roomInput = document.getElementById('room');
      var currentRoom = roomInput ? roomInput.value.trim() : '';
      if (!currentRoom) {
        var href = window.location.href;
        var meetSlug = href.indexOf('/meet-group/') !== -1 ? '/meet-group/' : '/buddymeet/';
        var idx = href.indexOf(meetSlug);
        if (idx !== -1) {
          var targetGroupMeet = href.substring(0, idx + meetSlug.length) + 'group/';
          loadGroupTab(targetGroupMeet, true);
        } else {
          window.history.back();
        }
        return;
      }

      var delNonce = document.getElementById('_wpnonce_members_delete_room');
      var grpInput = document.getElementById('group_id');
      var delParams = new URLSearchParams();
      delParams.append('action', 'members_delete_room');
      delParams.append('room', currentRoom);
      delParams.append('group_id', grpInput ? grpInput.value : String(groupId || 0));
      delParams.append('_wpnonce', delNonce ? delNonce.value : '');

      fetch(getPmAjaxUrl(), {
        method: 'POST',
        credentials: 'same-origin',
        headers: {
          'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8'
        },
        body: delParams.toString()
      })
        .then(function (r) { return r.json(); })
        .then(function (res) {
          if (res && res.redirect) {
            window.location.href = res.redirect;
          }
        })
        .catch(function () {});
      return;
    }

    var submitBtn = e.target.closest('#send-invite-form.pt-private-meet-form #sendInviteButton');
    if (submitBtn) {
      e.preventDefault();
      if (pmSending || pmSelectedIds.size === 0) {
        return;
      }

      var roomEl = document.getElementById('room');
      var activeRoomId = roomEl ? roomEl.value.trim() : '';
      var roomNameEl = document.getElementById('room_name');
      var roomNameVal = roomNameEl ? roomNameEl.value.trim() : '';

      if (!activeRoomId && !roomNameVal && roomNameEl) {
        roomNameEl.setCustomValidity(pmI18n.enterRoomName);
        roomNameEl.reportValidity();
        roomNameEl.focus();
        return;
      }

      pmSending = true;
      submitBtn.disabled = true;
      submitBtn.value = pmI18n.sendingInvites;

      var sendNonce = document.getElementById('_wpnonce_send_invites');
      var grpEl = document.getElementById('group_id');
      var bodyParams = new URLSearchParams();
      bodyParams.append('action', 'members_send_invites');
      pmSelectedIds.forEach(function (uid) {
        bodyParams.append('users[]', uid);
      });
      bodyParams.append('room_name', roomNameVal);
      if (activeRoomId) {
        bodyParams.append('room', activeRoomId);
      }
      bodyParams.append('group_id', grpEl ? grpEl.value : String(groupId || 0));
      bodyParams.append('initialize', activeRoomId === '' ? 'true' : 'false');
      bodyParams.append('_wpnonce', sendNonce ? sendNonce.value : '');

      fetch(getPmAjaxUrl(), {
        method: 'POST',
        credentials: 'same-origin',
        headers: {
          'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8'
        },
        body: bodyParams.toString()
      })
        .then(function (r) { return r.json(); })
        .then(function (res) {
          pmSending = false;
          if (res && res.redirect) {
            window.location.href = res.redirect;
            return;
          }
          var invitedSet = new Set(pmSelectedIds);
          pmSelectedIds.clear();
          syncHiddenInviteList();
          pmInitialMembers = pmInitialMembers.filter(function (m) {
            return !invitedSet.has(String(m.value));
          });
          pmCurrentMembers = pmCurrentMembers.filter(function (m) {
            return !invitedSet.has(String(m.value));
          });
          renderPmSuggestions();
          refreshPmButtons();
          showGroupToast({ message: pmI18n.invitesSentToast });
        })
        .catch(function () {
          pmSending = false;
          refreshPmButtons();
        });
    }
  });

  document.addEventListener('input', function (e) {
    if (!e.target) {
      return;
    }
    if (e.target.id === 'room_name') {
      e.target.setCustomValidity('');
      refreshPmButtons();
      return;
    }
    if (e.target.id === 'send-to-input') {
      var term = e.target.value.trim();
      pmVisibleLimit = 5;

      if (pmInitialMembers.length > 0) {
        if (!term) {
          pmCurrentMembers = pmInitialMembers.slice();
        } else {
          var folded = foldViText(term);
          pmCurrentMembers = pmInitialMembers.filter(function (m) {
            var hay = foldViText((m.name || '') + ' ' + (m.email || '') + ' ' + (m.login || '') + ' ' + (m.label || ''));
            return hay.indexOf(folded) !== -1;
          });
        }
        renderPmSuggestions();
      }

      clearTimeout(pmSearchTimer);
      pmSearchTimer = setTimeout(function () {
        if (!term && pmInitialMembers.length > 0) {
          return;
        }
        fetchPmMembersAjax(term);
      }, 250);
    }
  });

  document.addEventListener('change', function (e) {
    if (e.target && e.target.id === 'active-rooms') {
      var selRoom = e.target.value;
      var locHref = window.location.href;
      var mSlug = locHref.indexOf('meet-group/') !== -1 ? 'meet-group/' : 'buddymeet/';
      var idx = locHref.indexOf(mSlug);
      if (idx !== -1) {
        window.location.href = locHref.substring(0, idx) + mSlug + 'members/' + selRoom;
      }
    }
  });

  function ensureZoomMeetMounted() {
    var meetEl = document.querySelector('#meet[data-pt-zoom-config]');
    if (!meetEl) {
      return;
    }
    var rawCfg = meetEl.getAttribute('data-pt-zoom-config');
    if (!rawCfg) {
      return;
    }
    var parsedCfg = null;
    try {
      parsedCfg = JSON.parse(rawCfg);
    } catch (e) {
      return;
    }
    if (!parsedCfg) {
      return;
    }

    var ticks = 0;
    var timer = setInterval(function () {
      ticks++;
      if (typeof window.ptInitZoomMeet === 'function') {
        clearInterval(timer);
        window.ptInitZoomMeet(parsedCfg);
      } else if (ticks >= 30) {
        clearInterval(timer);
      }
    }, 150);
  }

  if (window.jQuery) {
    window.jQuery(document).on('ptGroupTabLoaded', function () {
      initPrivateMeetForm();
      ensureZoomMeetMounted();
    });
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', function () {
      initPrivateMeetForm();
      ensureZoomMeetMounted();
    });
  } else {
    initPrivateMeetForm();
    ensureZoomMeetMounted();
  }
})();
