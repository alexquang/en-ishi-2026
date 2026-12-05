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

  function normalizeUrl(url) {
    try {
      var u = new URL(url, window.location.origin);
      return u.origin + u.pathname.replace(/\/+$/, '') + '/' + u.search;
    } catch (e) {
      return url;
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

  function loadGroupTab(url, pushHistory) {
    var itemBody = document.getElementById('item-body');
    if (!itemBody) {
      window.location.href = url;
      return;
    }

    teardownActiveMeet(itemBody);

    if (activeController) {
      activeController.abort();
    }
    activeController = new AbortController();

    itemBody.classList.add('pt-tab-loading');

    fetch(url, {
      method: 'GET',
      credentials: 'same-origin',
      signal: activeController.signal,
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
        var parser = new DOMParser();
        var doc = parser.parseFromString(html, 'text/html');
        var fetchedBody = doc.getElementById('item-body');

        if (!fetchedBody) {
          window.location.href = url;
          return;
        }

        return syncStylesheets(doc)
          .then(function () {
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
            return executeItemBodyScripts(itemBody);
          })
          .then(function () {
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
        itemBody.classList.remove('pt-tab-loading');
        window.location.href = url;
      });
  }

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
    loadGroupTab(targetUrl.href, true);
  });

  window.addEventListener('popstate', function () {
    loadGroupTab(window.location.href, false);
  });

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

  // Meet -> Private Meeting: Show all members immediately on focus of #send-to-input
  document.addEventListener('focusin', function (e) {
    if (e.target && e.target.id === 'send-to-input' && window.jQuery && window.jQuery.fn && typeof window.jQuery.fn.autocomplete === 'function') {
      var $input = window.jQuery(e.target);
      if ($input.data('ui-autocomplete') || $input.data('autocomplete')) {
        $input.autocomplete('option', 'minLength', 0);
        $input.autocomplete('search', $input.val() || '');
      }
    }
  });
})();
