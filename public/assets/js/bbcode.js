/*
 * TorrentPier – Bull-powered BitTorrent tracker engine
 *
 * @copyright Copyright (c) 2005-2026 TorrentPier (https://torrentpier.com)
 * @link      https://github.com/torrentpier/torrentpier for the canonical source repository
 * @license   https://github.com/torrentpier/torrentpier/blob/master/LICENSE MIT License
 */

// BBCode control
function BBCode(obj) {
  var textarea = document.getElementById(obj);
  this.construct(textarea);
}

BBCode.prototype = {
  VK_TAB: 9,
  VK_ENTER: 13,
  VK_PAGE_UP: 33,
  BRK_OP: '[',
  BRK_CL: ']',
  textarea: null,
  stext: '',
  quoter: null,
  qouted_pid: null,
  collapseAfterInsert: false,
  replaceOnInsert: false,

  // Create new BBCode control
  construct: function (textarea) {
    this.textarea = textarea;
    this.tags = {};
    // Tag for quoting
    this.addTag('_quoter', function () {
      return '[quote="' + th.quoter + '"][qpost=' + th.qouted_pid + ']'
    }, '[/quote]\n', null, null, function () {
      th.collapseAfterInsert = true;
      return th._prepareMultiline(th.quoterText)
    });

    // Init events
    var th = this;
    addEvent(textarea, 'keydown', function (e) {
      return th.onKeyPress(e, 'down');
    });
    addEvent(textarea, 'keypress', function (e) {
      return th.onKeyPress(e, 'press');
    });
  },

  // Insert poster name or poster quotes to the text
  onclickPoster: function (name, post_id) {
    var sel = this.getSelection()[0];
    if (sel) {
      this.quoter = name;
      this.qouted_pid = post_id;
      this.quoterText = sel;
      this.insertTag('_quoter');
    } else {
      this.insertAtCursor("[b]" + name + '[/b], ');
    }
    return false;
  },

  // Quote selected text
  onclickQuoteSel: function () {
    var sel = this.getSelection()[0];
    if (sel) {
      this.insertAtCursor('[quote]' + sel + '[/quote]\n');
    } else {
      alert(typeof bbl !== 'undefined' && bbl.no_text_selected ? bbl.no_text_selected : 'No text selected');
    }
    return false;
  },

  // Quote selected text
  emoticon: function (em) {
    if (em) {
      this.insertAtCursor(' ' + em + ' ');
    } else {
      return false;
    }
    return false;
  },

  // Return current selection text
  getSelection: function () {
    var text = '';
    if (window.getSelection) {
      text = '' + window.getSelection();
    }
    if (text === '') text = this.stext;
    text = text.replace(/^\s+|\s+$/g, '');
    return [text, null];
  },

  // Insert string at cursor position of textarea
  insertAtCursor: function (text) {
    var t = this.textarea;
    t.focus();
    var start = this.replaceOnInsert ? t.selectionStart : t.selectionEnd;
    var end = t.selectionEnd;
    var sel1 = t.value.substr(0, start);
    var sel2 = t.value.substr(end);
    t.value = sel1 + text + sel2;
    t.setSelectionRange(start + text.length, start + text.length);
  },

  // Surround piece of textarea text with tags
  surround: function (open, close, fTrans) {
    var t = this.textarea;
    t.focus();
    if (!fTrans) fTrans = function (t) {
      return t;
    };

    var text = this.getSelection()[0];
    if (text === null) return false;

    var notEmpty = text !== '';
    var start = t.selectionStart;
    var end = t.selectionEnd;
    var top = t.scrollTop;
    var sel1 = t.value.substr(0, start);
    var sel2 = t.value.substr(end);
    var sel = fTrans(t.value.substr(start, end - start));
    var inner = open + sel + close;
    t.value = sel1 + inner + sel2;
    if (sel !== '') {
      t.setSelectionRange(start, start + inner.length);
      notEmpty = true;
    } else {
      t.setSelectionRange(start + open.length, start + open.length);
      notEmpty = false;
    }
    t.scrollTop = top;
    if (this.collapseAfterInsert) t.setSelectionRange(start + inner.length, start + inner.length);
    this.collapseAfterInsert = false;
    return notEmpty;
  },

  // Internal function for cross-browser event cancellation.
  _cancelEvent: function (e) {
    if (e.preventDefault) e.preventDefault();
    if (e.stopPropagation) e.stopPropagation();
    return e.returnValue = false;
  },

  // Available key combinations and these interpretaions for BB are
  // TAB              - Insert TAB char
  // CTRL-TAB         - Next form field (usual TAB)
  // SHIFT-ALT-PAGEUP - Add an Attachment
  // ALT-ENTER        - Preview
  // CTRL-ENTER       - Submit
  onKeyPress: function (e, type) {
    // Try to match all the hot keys.
    var key = String.fromCharCode(e.keyCode ? e.keyCode : e.charCode);
    for (var id in this.tags) {
      var tag = this.tags[id];
      // Pressed control key?
      if (tag.ctrlKey && !e[tag.ctrlKey + "Key"]) continue;
      // Pressed needed key?
      if (!tag.key || key.toUpperCase() !== tag.key.toUpperCase()) continue;
      // Insert
      if (e.type === "keydown") this.insertTag(id);
      // Reset event
      return this._cancelEvent(e);
    }

    // Tab
    if (type === 'press' && e.keyCode === this.VK_TAB && !e.shiftKey && !e.ctrlKey && !e.altKey) {
      this.insertAtCursor('[tab]');
      return this._cancelEvent(e);
    }

    // Ctrl+Tab
    if (e.keyCode === this.VK_TAB && !e.shiftKey && e.ctrlKey && !e.altKey) {
      this.textarea.form.post.focus();
      return this._cancelEvent(e);
    }

    // Hot keys
    var form = this.textarea.form;
    var submitter = null;
    if (e.keyCode === this.VK_PAGE_UP && e.shiftKey && !e.ctrlKey && e.altKey) submitter = form.add_attachment_box;
    if (e.keyCode === this.VK_ENTER && !e.shiftKey && !e.ctrlKey && e.altKey) submitter = form.preview;
    if (e.keyCode === this.VK_ENTER && !e.shiftKey && e.ctrlKey && !e.altKey) submitter = form.post;
    if (submitter) {
      submitter.click();
      return this._cancelEvent(e);
    }

    return true;
  },

  // Adds a BB tag to the list
  addTag: function (id, open, close, key, ctrlKey, multiline) {
    if (!ctrlKey) ctrlKey = "ctrl";
    var tag = {};
    tag.id = id;
    tag.open = open;
    tag.close = close;
    tag.key = key;
    tag.ctrlKey = ctrlKey;
    tag.multiline = multiline;
    tag.elt = this.textarea.form[id];
    this.tags[id] = tag;
    // Setup events
    var elt = tag.elt;
    if (elt) {
      var th = this;
      if (elt.type && elt.type.toUpperCase() === "BUTTON") {
        addEvent(elt, 'click', function () {
          th.insertTag(id);
          return false;
        });
      }
      if (elt.tagName && elt.tagName.toUpperCase() === "SELECT") {
        addEvent(elt, 'change', function () {
          th.insertTag(id);
          return false;
        });
      }
    } else {
      if (id && id.indexOf('_') !== 0) return alert("addTag('" + id + "'): no such element in the form");
    }
  },

  // Inserts the tag with specified ID
  insertTag: function (id) {
    // Find tag
    var tag = this.tags[id];
    if (!tag) return alert("Unknown tag ID: " + id);

    // Open tag is generated by callback?
    var op = tag.open;
    if (typeof (tag.open) === "function") op = tag.open(tag.elt);
    var cl = tag.close !== null ? tag.close : "/" + op;

    // Use "[" if needed
    if (op.charAt(0) !== this.BRK_OP) op = this.BRK_OP + op + this.BRK_CL;
    if (cl && cl.charAt(0) !== this.BRK_OP) cl = this.BRK_OP + cl + this.BRK_CL;

    this.surround(op, cl, !tag.multiline ? null : tag.multiline === true ? this._prepareMultiline : tag.multiline);
  },

  _prepareMultiline: function (text) {
    text = text.replace(/\s+$/, '');
    text = text.replace(/^([ \t]*\r?\n)+/, '');
    if (text.indexOf("\n") >= 0) text = "\n" + text + "\n";
    return text;
  }
};

function initPostBBCode(context) {
  $('span.post-hr', context).html('<hr align="left" />');
  initCodes(context);
  initQuotes(context);
  initExternalLinks(context);
  initPostImages(context);
  initSpoilers(context);
  initMedia(context);
}

function initCodes(context) {
  $('div.c-body', context).each(function () {
    var $c = $(this);
    $c.before('<div class="c-head"><b>' + bbl['code'] + ':</b></div>');
  });
}

function initQuotes(context) {
  $('div.q', context).each(function () {
    var $q = $(this);
    var name = $q.attr('head');
    var $head;
    if (name) {
      $head = $('<div class="q-head"><b></b> ' + bbl['wrote'] + ':</div>');
      $head.find('b').first().text(name);
    } else {
      $head = $('<div class="q-head"><b>' + bbl['quote'] + '</b></div>');
    }
    var quoted_pid = $q.children('u.q-post:first').text();
    if (quoted_pid) {
      var on_this_page = !!document.getElementById('post_' + quoted_pid);
      var encoded_pid = encodeURIComponent(quoted_pid);
      var href = on_this_page
        ? '#' + encoded_pid
        : './viewtopic?p=' + encoded_pid + '#' + encoded_pid;
      var $a = $('<a></a>').attr({
        href: href,
        title: bbl['quoted_post']
      });
      $a.append($('<img alt=""/>').attr({
        src: bb_url + 'assets/images/theme/icon_latest_reply.gif',
        'class': 'icon2'
      }));
      $head.append(' ').append($a);
    }
    $head.insertBefore($q);
  });
}

function initPostImages(context) {
  if (hidePostImg) return;
  var $in_spoilers = $('div.sp-body var.postImg', context);
  $('var.postImg', context).not($in_spoilers).each(function () {
    var $v = $(this);
    var rawSrc = $v.attr('title');
    if (typeof rawSrc !== 'string') return;
    var parsed;
    try {
      parsed = new URL(rawSrc, document.baseURI);
    } catch (_) {
      return;
    }
    if (parsed.protocol !== 'http:' && parsed.protocol !== 'https:') return;
    var src = parsed.href;
    var imgEl = document.createElement('img');
    imgEl.alt = 'pic';
    imgEl.className = $v.attr('class') || '';
    imgEl.src = src;
    var $img = fixPostImage($(imgEl));
    var maxW = ($v.hasClass('postImgAligned')) ? postImgAligned_MaxWidth : postImg_MaxWidth;
    $img.bind('click', function () {
      return imgFit(this, maxW);
    });
    if (user.opt_js.i_aft_l) {
      $('#preload').append($img);
      var aEl = document.createElement('a');
      aEl.target = '_blank';
      aEl.href = src;
      var loadingImg = document.createElement('img');
      loadingImg.alt = '';
      loadingImg.src = bb_url + 'assets/images/pic_loading.gif';
      aEl.appendChild(loadingImg);
      $v.empty().append(aEl);
      $img.one('load', function () {
        imgFit(this, maxW);
        $v.empty().append(this);
      });
    } else {
      $img.one('load', function () {
        imgFit(this, maxW)
      });
      $v.empty().append($img);
    }
  });
}

function initSpoilers(context) {
  $('div.sp-body', context).each(function () {
    var $sp_body = $(this);
    var name = $.trim(this.title) || '' + bbl['spoiler_head'] + '';
    var no_sp_open = ($.trim($sp_body.data('no-sp-open')) === "true") ? ' ignore-sp-open' : '';
    this.title = '';
    var $sp_head = $('<div class="sp-head folded clickable' + no_sp_open + '"></div>').text(name);
    $sp_head.insertBefore($sp_body).click(function (e) {
      if (!$sp_body.hasClass('inited')) {
        initPostImages($sp_body);
        var $sp_fold_btn = $('<div class="sp-fold clickable">[' + bbl['spoiler_close'] + ']</div>').click(function () {
          $.scrollTo($sp_head, {duration: 200, axis: 'y', offset: -200});
          $sp_head.click().animate({opacity: 0.1}, 500).animate({opacity: 1}, 700);
        });
        $sp_body.prepend('<div class="clear"></div>').append('<div class="clear"></div>').append($sp_fold_btn).addClass('inited');
      }
      if (e.shiftKey) {
        e.stopPropagation();
        e.shiftKey = false;
        var fold = $(this).hasClass('unfolded');
        $('div.sp-head', $($sp_body.parents('td')[0])).filter(function () {
          return $(this).hasClass('unfolded') ? fold : !fold
        }).click();
      } else {
        $(this).toggleClass('unfolded');
        $sp_body.slideToggle('fast');
      }
    });
  });
}

function initExternalLinks(context) {
  var context = context || 'body';
  if (ExternalLinks_InNewWindow) {
    $("a.postLink:not([href*='" + window.location.hostname + "/'])", context).attr({target: '_blank'});
  }
}

function fixPostImage($img) {
  var banned_image_hosts = /imagebanana|hidebehind/i;
  var src = $img[0].src;
  if (src.match(banned_image_hosts)) {
    $img.wrap($('<a></a>').attr({href: src, target: '_blank'})).attr({
      src: "" + bb_url + "assets/images/smiles/tr_oops.gif", title: "" + bbl['scr_rules'] + ""
    });
  }
  return $img;
}

function initMedia(context) {
  $('a.postLink', context).each(function () {
    var link = this;
    if (typeof link.href !== 'string') {
      return;
    }
    var match = link.href.match(/^https?:\/\/(?:(?:www\.)?youtube\.com\/watch\?(?:[^#]*&)?v=([A-Za-z0-9_-]+)(?:[&#].*)?|youtu\.be\/([A-Za-z0-9_-]+)(?:[?#].*)?)$/i);
    if (!match) {
      return;
    }
    var videoId = match[1] || match[2];
    if (!/^[A-Za-z0-9_-]+$/.test(videoId)) {
      return;
    }
    var a = document.createElement('span');
    a.className = 'YTLink';
    var btn = document.createElement('span');
    btn.title = bbl['play_on'];
    btn.className = 'YTLinkButton';
    btn.innerHTML = '&#9658;';
    window.addEvent(btn, 'click', function () {
      var vhref = 'https://www.youtube.com/embed/' + encodeURIComponent(videoId) + '?wmode=opaque';
      var rawText = $.trim(link.textContent || link.innerText || '') || link.href;
      var safeTitle = $('<b></b>').text(rawText).prop('outerHTML');
      $('#Panel_youtube').remove();
      ypanel('youtube', {
        title: safeTitle,
        resizing: 0,
        width: 862,
        height: 550,
        content: '<iframe width="853" height="493" frameborder="0" allowfullscreen="" src="' + vhref + '"></iframe>'
      });
    });
    a.appendChild(btn);
    link.parentNode.insertBefore(a, link);
    a.appendChild(link);
  });
}

$(document).ready(function () {
  $('div.post_wrap, div.signature').each(function () {
    initPostBBCode($(this))
  });
});
