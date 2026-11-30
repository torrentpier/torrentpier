/*
 * TorrentPier – Bull-powered BitTorrent tracker engine
 *
 * @copyright Copyright (c) 2005-2026 TorrentPier (https://torrentpier.com)
 * @link      https://github.com/torrentpier/torrentpier for the canonical source repository
 * @license   https://github.com/torrentpier/torrentpier/blob/master/LICENSE MIT License
 */

// prototype $
function $p() {
  var elements = [];
  for (var i = 0; i < arguments.length; i++) {
    var element = arguments[i];
    if (typeof element === 'string') element = document.getElementById(element);
    if (arguments.length === 1) return element;
    elements.push(element);
  }
  return elements;
}

function addEvent(obj, type, fn) {
  obj.addEventListener(type, fn, false);
  EventCache.add(obj, type, fn);
}

var EventCache = function () {
  var listEvents = [];
  return {
    listEvents: listEvents,
    add: function (node, sEventName, fHandler) {
      listEvents.push(arguments);
    },
    flush: function () {
      for (var i = listEvents.length - 1; i >= 0; i--) {
        var item = listEvents[i];
        item[0].removeEventListener(item[1], item[2], item[3]);
      }
    }
  };
}();

function imgFit(img, maxW) {
  img.title = 'Image Dimensions: ' + img.width + ' x ' + img.height;
  if (img.width > maxW) {
    img.height = Math.round((maxW / img.width) * img.height);
    img.width = maxW;
    img.title = 'Click on the image to view it full size';
    img.style.cursor = 'move';
    return false;
  } else if (img.width === maxW && img.width < img.naturalWidth) {
    img.height = img.naturalHeight;
    img.width = img.naturalWidth;
    img.title = 'Image Dimensions: ' + img.naturalWidth + ' x ' + img.naturalHeight;
    return false;
  } else {
    return true;
  }
}

function toggle_block(id) {
  var el = document.getElementById(id);
  el.style.display = (el.style.display === 'none') ? '' : 'none';
}

function toggle_disabled(id, val) {
  document.getElementById(id).disabled = (val) ? 0 : 1;
}

function rand(min, max) {
  return min + Math.floor((max - min + 1) * Math.random());
}

// Cookie functions
/**
 * name       Name of the cookie
 * value      Value of the cookie
 * [days]     Number of days to remain active (default: end of current session)
 * [path]     Path where the cookie is valid (default: path of calling document)
 * [domain]   Domain where the cookie is valid
 *            (default: domain of calling document)
 * [secure]   Boolean value indicating if the cookie transmission requires a
 *            secure transmission
 * [sameSite] Controls the SameSite attribute of the cookie
 *            Possible values: "Lax", "Strict", "None"
 *            If "None" is used, Secure should be true
 */
function setCookie(name, value, days, path, domain, secure, sameSite) {
  let expires = '';

  if (days !== 'SESSION') {
    let date = new Date();
    days = days || 365;
    date.setTime(date.getTime() + days * 24 * 60 * 60 * 1000);
    expires = date.toGMTString();
  }

  document.cookie =
    name + '=' + encodeURIComponent(value)
    + (expires ? '; expires=' + expires : '')
    + (path ? '; path=' + path : (typeof cookiePath !== 'undefined' ? '; path=' + cookiePath : ''))
    + (domain ? '; domain=' + domain : (typeof cookieDomain !== 'undefined' ? '; domain=' + cookieDomain : ''))
    + (secure ? '; secure' : (typeof cookieSecure !== 'undefined' && cookieSecure ? '; secure' : ''))
    + (sameSite ? '; samesite=' + sameSite : (typeof cookieSameSite !== 'undefined' ? '; samesite=' + cookieSameSite : ''));
}

/**
 * Returns a string containing value of specified cookie,
 *   or null if cookie does not exist.
 */
function getCookie(name) {
  var c, RE = new RegExp('(^|;)\\s*' + name + '\\s*=\\s*([^\\s;]+)', 'g');
  return (c = RE.exec(document.cookie)) ? c[2] : null;
}

/**
 * name      name of the cookie
 * [path]    path of the cookie (must be same as path used to create cookie)
 * [domain]  domain of the cookie (must be same as domain used to create cookie)
 */
function deleteCookie(name, path, domain) {
  setCookie(name, '', -1, path, domain);
}

// Menus
var Menu = {
  hideSpeed: 'fast', offsetCorrection_X: -4, offsetCorrection_Y: 2,

  activeMenuId: null,  //  currently opened menu (from previous click)
  clickedMenuId: null,  //  menu to show up
  $root: null,  //  root element for menu with "href = '#clickedMenuId'"
  $menu: null,  //  clicked menu
  positioningType: null,  //  reserved
  outsideClickWatch: false, //  prevent multiple $(document).click binding

  clicked: function ($root) {
    $root.blur();
    this.clickedMenuId = this.getMenuId($root);
    this.$menu = $(this.clickedMenuId);
    this.$root = $root;
    this.toggle();
  },

  hovered: function ($root) {
    if (this.activeMenuId && this.activeMenuId !== this.getMenuId($root)) {
      this.clicked($root);
    }
  },

  unhovered: function ($root) {
  },

  getMenuId: function ($el) {
    var href = $el.attr('href');
    return href.substr(href.indexOf('#'));
  },

  setLocation: function () {
    var CSS = this.$root.offset();
    CSS.top += this.$root.height() + this.offsetCorrection_Y;
    var curTop = parseInt(CSS.top);
    var tCorner = $(document).scrollTop() + $(window).height() - 20;
    var maxVisibleTop = Math.min(curTop, Math.max(0, tCorner - this.$menu.height()));
    if (curTop !== maxVisibleTop) {
      CSS.top = maxVisibleTop;
    }
    CSS.left += this.offsetCorrection_X;
    var curLeft = parseInt(CSS.left);
    var rCorner = $(document).scrollLeft() + $(window).width() - 6;
    var maxVisibleLeft = Math.min(curLeft, Math.max(0, rCorner - this.$menu.width()));
    if (curLeft !== maxVisibleLeft) {
      CSS.left = maxVisibleLeft;
    }
    this.$menu.css(CSS);
  },

  fixLocation: function () {
    var $menu = this.$menu;
    var curLeft = parseInt($menu.css('left'));
    var rCorner = $(document).scrollLeft() + $(window).width() - 6;
    var maxVisibleLeft = Math.min(curLeft, Math.max(0, rCorner - $menu.width()));
    if (curLeft !== maxVisibleLeft) {
      $menu.css('left', maxVisibleLeft);
    }
    var curTop = parseInt($menu.css('top'));
    var tCorner = $(document).scrollTop() + $(window).height() - 20;
    var maxVisibleTop = Math.min(curTop, Math.max(0, tCorner - $menu.height()));
    if (curTop !== maxVisibleTop) {
      $menu.css('top', maxVisibleTop);
    }
  },

  toggle: function () {
    if (this.activeMenuId && this.activeMenuId !== this.clickedMenuId) {
      $(this.activeMenuId).hide(this.hideSpeed);
    }
    // toggle clicked menu
    if (this.$menu.is(':visible')) {
      this.$menu.hide(this.hideSpeed);
      this.activeMenuId = null;
    } else {
      this.showClickedMenu();
      if (!this.outsideClickWatch) {
        $(document).one('mousedown', function (e) {
          Menu.hideClickWatcher(e);
        });
        this.outsideClickWatch = true;
      }
    }
  },

  showClickedMenu: function () {
    this.setLocation();
    this.$menu.css({display: 'block'});
    // this.fixLocation();
    this.activeMenuId = this.clickedMenuId;
  },

  // hide if clicked outside of menu
  hideClickWatcher: function (e) {
    this.outsideClickWatch = false;
    this.hide(e);
  },

  hide: function (e) {
    if (this.$menu) {
      this.$menu.hide(this.hideSpeed);
    }
    this.activeMenuId = this.clickedMenuId = this.$menu = null;
  }
};

$(document).ready(function () {
  var _csrfToken = $('meta[name="csrf-token"]').attr('content') || '';
  if (_csrfToken) {
    // Resolve url against current location and compare origins so absolute
    // same-origin URLs (e.g. SITE_URL-prefixed AJAX endpoints) are not skipped
    // and protocol-relative cross-origin URLs do not leak the token.
    var _isSameOrigin = function (url) {
      if (!url) return true;
      try {
        return new URL(url, window.location.href).origin === window.location.origin;
      } catch (e) {
        return true;
      }
    };

    $.ajaxSetup({
      beforeSend: function (xhr, settings) {
        if (settings.crossDomain) return;
        if (/^(GET|HEAD|OPTIONS)$/i.test(settings.type || 'GET')) return;
        if (!_isSameOrigin(settings.url || '')) return;
        xhr.setRequestHeader('X-CSRF-Token', _csrfToken);
      }
    });
    // Inject hidden _token at submit time so dynamically-added forms are covered
    // and the token never leaks to a form action pointing at another origin.
    $(document).on('submit', 'form', function () {
      if ((this.method || '').toUpperCase() !== 'POST') return;
      if (!_isSameOrigin($(this).attr('action') || '')) return;
      if ($(this).find('input[name="_token"]').length) return;
      $('<input>').attr({ type: 'hidden', name: '_token', value: _csrfToken }).appendTo(this);
    });
  }

  var _csrfRefreshPromise = null;
  window._csrfRefreshAndRetry = function (settings) {
    if (!settings || settings._csrfRetried) return null;
    if (!_csrfRefreshPromise) {
      _csrfRefreshPromise = $.ajax({ url: (typeof ajax !== 'undefined' && ajax.baseUrl ? ajax.baseUrl : '') + '/api/csrf', method: 'GET', dataType: 'json', global: false })
        .always(function () { _csrfRefreshPromise = null; });
    }
    return _csrfRefreshPromise.then(function (resp) {
      if (!resp || !resp.token) return $.Deferred().reject().promise();
      _csrfToken = resp.token;
      $('meta[name="csrf-token"]').attr('content', resp.token);
      $('input[name="_token"]').val(resp.token);
      var retrySettings = $.extend({}, settings, { _csrfRetried: true });
      if (retrySettings.data && typeof retrySettings.data === 'object') {
        retrySettings.data = $.extend({}, retrySettings.data, { _token: resp.token });
      } else if (typeof retrySettings.data === 'string') {
        retrySettings.data = retrySettings.data.replace(/(^|&)_token=[^&]*/g, '$1_token=' + encodeURIComponent(resp.token));
      }
      return $.ajax(retrySettings);
    });
  };

  // Menus
  $('body').append($('div.menu-sub'));
  $('a.menu-root')
    .click(function (e) {
      e.preventDefault();
      Menu.clicked($(this));
      return false;
    })
    .hover(function () {
      Menu.hovered($(this));
      return false;
    }, function () {
      Menu.unhovered($(this));
      return false;
    });
  $('div.menu-sub')
    .mousedown(function (e) {
      e.stopPropagation();
    })
    .find('a')
    .click(function (e) {
      Menu.hide(e);
    });
  // Input hints
  $('input')
    .filter('.hint').one('focus', function () {
    $(this).val('').removeClass('hint');
  })
    .end()
    .filter('.error').one('focus', function () {
    $(this).removeClass('error');
  });
});

//
// Ajax
//
function Ajax(handlerURL, requestType, dataType) {
  this.baseUrl = handlerURL.replace(/\/ajax\/?$/, '');
  this.type = requestType;
  this.dataType = dataType;
  this.errors = {};
}

Ajax.prototype = {
  init: {},  // init functions (run before submit, after triggering ajax event)
  callback: {},  // callback functions (response handlers)
  state: {},  // current action state
  request: {},  // request data
  params: {},  // action params, format: ajax.params[ElementID] = { param: "val" ... }
  hide_loading: null,

  // Action to endpoint mapping
  endpoints: {
    // Guest
    'view_post': '/api/ajax/view-post',
    'posts': '/api/ajax/posts',
    'thx': '/api/ajax/thx',
    'view_torrent': '/api/ajax/view-torrent',
    'user_register': '/api/ajax/user-register',
    'index_data': '/api/ajax/index-data',
    'ffprobe_info': '/api/ajax/ffprobe-info',
    // User
    'avatar': '/api/ajax/avatar',
    'passkey': '/api/ajax/passkey',
    'change_torrent': '/api/ajax/change-torrent',
    'change_tor_status': '/api/ajax/change-tor-status',
    'manage_group': '/api/ajax/manage-group',
    'callseed': '/api/ajax/callseed',
    // Mod
    'mod_action': '/api/ajax/mod-action',
    'topic_tpl': '/api/ajax/topic-tpl',
    'group_membership': '/api/ajax/group-membership',
    'post_mod_comment': '/api/ajax/post-mod-comment',
    // Admin
    'edit_user_profile': '/api/ajax/edit-user-profile',
    'change_user_rank': '/api/ajax/change-user-rank',
    'change_user_opt': '/api/ajax/change-user-opt',
    'manage_user': '/api/ajax/manage-user',
    'manage_admin': '/api/ajax/manage-admin',
    'sitemap': '/api/ajax/sitemap'
  },

  getEndpoint: function (action) {
    if (!this.endpoints[action]) {
      console.error('Unknown ajax action: ' + action);
    }
    return this.baseUrl + this.endpoints[action];
  },

  exec: function (request, hide_loading = false) {
    this.request[request.action] = request;
    this.hide_loading = hide_loading;
    $.ajax({
      url: this.getEndpoint(request.action), type: this.type, dataType: this.dataType, data: request, success: ajax.success, error: ajax.error
    });
  },

  success: function (response) {
    var action = response.action;
    // raw_output normally might contain only error messages (if php.ini.display_errors == 1)
    if (response.raw_output) {
      $('body').prepend(response.raw_output);
    }
    if (response.update_ids) {
      for (var id in response.update_ids) {
        $('#' + id).html(response.update_ids[id]);
      }
    }
    if (response.prompt_password) {
      var user_password = prompt('To access this feature, please enter your password', '');
      if (user_password) {
        var req = ajax.request[action];
        req.user_password = user_password;
        ajax.exec(req);
      } else {
        ajax.clearActionState(action);
        ajax.showErrorMsg('Incorrect password entered');
      }
    } else if (response.prompt_confirm) {
      if (window.confirm(response.confirm_msg)) {
        var req = ajax.request[action];
        req.confirmed = 1;
        ajax.exec(req);
      } else {
        ajax.clearActionState(action);
      }
    } else if (response.error_code) {
      ajax.showErrorMsg(response.error_msg);
      $('.loading-1').removeClass('loading-1').html('error');
    } else {
      ajax.callback[action](response);
      ajax.clearActionState(action);
    }
    if (response.console_log) {
      console.log(response.console_log);
    }
  },

  error: function (xml, desc) {
  },

  clearActionState: function (action) {
    ajax.state[action] = ajax.request[action] = '';
  },

  showErrorMsg: function (msg) {
    alert(msg);
  },

  callInitFn: function (event) {
    event.stopPropagation();
    var params = ajax.params[$(this).attr('id')];
    var action = params.action;
    if (ajax.state[action] === 'readyToSubmit' || ajax.state[action] === 'error') {
      return false;
    } else {
      ajax.state[action] = 'readyToSubmit';
    }
    ajax.init[action](params);
  },

  setStatusBoxPosition: function ($el) {
    var newTop = $(document).scrollTop();
    var rCorner = $(document).scrollLeft() + $(window).width() - 8;
    var newLeft = Math.max(0, rCorner - $el.width());
    $el.css({top: newTop, left: newLeft});
  },

  makeEditable: function (rootElementId, editableType) {
    var $root = $('#' + rootElementId);
    var $editable = $('.editable', $root);
    var inputsHtml = $('#editable-tpl-' + editableType).html();
    $editable.hide().after(inputsHtml);
    var $inputs = $('.editable-inputs', $root);
    var currentText = $.trim($editable.text());
    if (editableType === 'input' || editableType === 'textarea') {
      $('.editable-value', $inputs).val(currentText);
    }
    var $select = $('select.editable-value', $inputs);
    if ($select.length) {
      $select.find('option').each(function () {
        if ($.trim($(this).text()) === currentText) {
          $select.val($(this).val());
          return false;
        }
      });
    }
    $('input.editable-submit', $inputs).click(function () {
      var params = ajax.params[rootElementId];
      var $val = $('.editable-value', '#' + rootElementId);
      params.value = ($val.length === 1) ? $val.val() : $val.filter(':checked').val();
      params.submit = true;
      ajax.init[params.action](params);
    });
    $('input.editable-cancel', $inputs).click(function () {
      ajax.restoreEditable(rootElementId);
    });
    $inputs.show().find('.editable-value').focus();
    $root.removeClass('editable-container');
  },

  restoreEditable: function (rootElementId, newValue) {
    var $root = $('#' + rootElementId);
    var $editable = $('.editable', $root);
    $('.editable-inputs', $root).remove();
    if (newValue !== undefined && newValue !== null) {
      $editable.text(newValue);
    }
    $editable.show();
    ajax.clearActionState(ajax.params[rootElementId].action);
    ajax.params[rootElementId].submit = false;
    $root.addClass('editable-container');
  }
};

$(document).ready(function () {
  // Setup ajax-loading box
  $("#ajax-loading").ajaxStart(function () {
    if (ajax.hide_loading === false) {
      $("#ajax-error").hide();
      $(this).show();
      ajax.setStatusBoxPosition($(this));
    }
  });
  $("#ajax-loading").ajaxStop(function () {
    if (ajax.hide_loading === false) {
      $(this).hide();
    }
  });

  // Setup ajax-error box
  $("#ajax-error").ajaxError(function (event, xml, settings) {
    var status = xml.status;
    var $box = $(this);
    if (status === 419) {
      var retry = window._csrfRefreshAndRetry && window._csrfRefreshAndRetry(settings);
      if (retry) {
        retry.fail(function () {
          $box.html('<b>Session expired.</b> Please reload the page to continue.').show();
          ajax.setStatusBoxPosition($box);
        });
        return;
      }
      $box.html('<b>Session expired.</b> Please reload the page to continue.').show();
      ajax.setStatusBoxPosition($box);
      return;
    }
    var text = xml.statusText;
    if (status === 200) {
      status = '';
      text = 'invalid data format';
    } else if (!text || text === 'error') {
      text = 'Server Error';
    }
    var url = (settings && settings.url) || xml.responseURL || '';
    var body = xml.responseJSON;
    if (!body && xml.responseText) {
      try { body = JSON.parse(xml.responseText); } catch (e) {}
    }
    var urlPart = url ? "Error in: <i>" + $('<span>').text(url).html() + "</i><br />" : '';
    var detail = (body && body.error_msg)
      ? '<br />' + $('<span>').text(body.error_msg).prop('outerHTML')
      : '';
    $box.html(urlPart + "<b>" + status + " " + text + "</b>" + detail).show();
    ajax.setStatusBoxPosition($box);
  });

  // Bind ajax events
  $('var.ajax-params').each(function () {
    // Convert JS object literal to valid JSON (quote unquoted keys)
    var jsonStr = $(this).html().replace(/(\w+):/g, '"$1":');
    var params = JSON.parse(jsonStr);
    params.event = params.event || 'dblclick';
    ajax.params[params.id] = params;
    $("#" + params.id).bind(params.event, ajax.callInitFn);
    if (params.event === 'click' || params.event === 'dblclick') {
      $("#" + params.id).addClass('editable-container');
    }
  });
});

/**
 * Autocomplete password
 **/
function generatePassword(length) {
  const lowercaseChars = "abcdefghijklmnopqrstuvwxyz";
  const uppercaseChars = "ABCDEFGHIJKLMNOPQRSTUVWXYZ";
  const numberChars = "0123456789";
  const specialChars = "!@#$%^&*()_+~`|}{[]:;?><,./-=";

  let password = [
    getRandomChar(lowercaseChars),
    getRandomChar(uppercaseChars),
    getRandomChar(numberChars),
    getRandomChar(specialChars)
  ];

  for (let i = 4; i < length; i++) {
    password.push(getRandomChar(lowercaseChars));
  }

  password = password.sort(() => Math.random() - 0.5);
  return password.slice(0, length).join("");
}

function getRandomChar(charSet) {
  return charSet[Math.floor(Math.random() * charSet.length)];
}

var autocomplete = function (noCenter = false, passwordLength = 10) {
  let string_result = generatePassword(passwordLength);
  var _popup_left = (Math.ceil(window.screen.availWidth / 2) - 150);
  var _popup_top = (Math.ceil(window.screen.availHeight / 2) - 50);

  if (!noCenter) {
    $("div#autocomplete_popup").css({
      left: _popup_left + "px", top: _popup_top + "px"
    }).show(1000);
  } else {
    $("div#autocomplete_popup").show(1000);
  }

  $("input#pass, input#pass_confirm, div#autocomplete_popup input").each(function () {
    $(this).val(string_result);
  });
};

$(document).ready(function () {
  $("span#autocomplete").click(function () {
    autocomplete(false, $(this).data('password-length'));
  });

  var _X, _Y;
  var _bMoveble = false;

  $("div#autocomplete_popup div.title").mousedown(function (event) {
    _bMoveble = true;
    _X = event.clientX;
    _Y = event.clientY;
  });

  $("div#autocomplete_popup div.title").mousemove(function (event) {
    var jFrame = $("div#autocomplete_popup");
    var jFLeft = parseInt(jFrame.css("left"));
    var jFTop = parseInt(jFrame.css("top"));

    if (_bMoveble) {
      if (event.clientX < _X) {
        jFrame.css("left", jFLeft - (_X - event.clientX) + "px");
      } else {
        jFrame.css("left", (jFLeft + (event.clientX - _X)) + "px");
      }

      if (event.clientY < _Y) {
        jFrame.css("top", jFTop - (_Y - event.clientY) + "px");
      } else {
        jFrame.css("top", (jFTop + (event.clientY - _Y)) + "px");
      }

      _X = event.clientX;
      _Y = event.clientY;
    }
  });

  $("div#autocomplete_popup div.title").mouseup(function () {
    _bMoveble = false;
  }).mouseout(function () {
    _bMoveble = false;
  });
});

/**
 * Dark mode toggle
 **/
$(document).ready(function() {
  // Check for saved dark mode preference
  var darkModeEnabled = getCookie('dark_mode') === '1';

  // Apply dark mode if enabled
  if (darkModeEnabled) {
    $('body').addClass('dark-mode');
    $('.theme-icon').text('🌙');
  }

  // Toggle dark mode on link click
  $('.dark-mode-toggle').click(function(e) {
    e.preventDefault();
    var isDarkMode = $('body').hasClass('dark-mode');

    if (isDarkMode) {
      // Switch to light mode
      $('body').removeClass('dark-mode');
      $('.theme-icon').text('☀️');
      setCookie('dark_mode', '0', 365);
    } else {
      // Switch to dark mode
      $('body').addClass('dark-mode');
      $('.theme-icon').text('🌙');
      setCookie('dark_mode', '1', 365);
    }
  });
});
