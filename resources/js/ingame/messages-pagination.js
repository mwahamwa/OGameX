(function () {
  var originalInitDetailMessages = ogame.messages.initDetailMessages;

  ogame.messages.initDetailMessages = function (commentsAllowed) {
    originalInitDetailMessages.call(ogame.messages, commentsAllowed);

    $(".overlayDiv ul.pagination")
      .off("click.msgPagination")
      .on("click.msgPagination", "li.p_li a", function (e) {
        e.preventDefault();
        e.stopPropagation();
        e.stopImmediatePropagation();

        var $link = $(this);
        if ($link.hasClass("disabled") || $link.hasClass("active")) {
          return false;
        }

        var messageId = $link.data("messageid");
        var tab = $link.data("tab");
        var subtab = $link.data("subtab");

        if (!messageId) {
          return false;
        }

        var url = "/ajax/messages/" + messageId;
        if (tab) {
          url += "?tab=" + encodeURIComponent(tab);
          if (subtab) {
            url += "&subtab=" + encodeURIComponent(subtab);
          }
        }

        var $overlayDiv = $link.closest(".overlayDiv");
        if ($overlayDiv.length === 0) {
          $overlayDiv = $(".overlayDiv");
        }

        var $uiDialog = $overlayDiv.closest(".ui-dialog");
        var dialogWidth = $uiDialog.length ? $uiDialog.width() : null;
        var dialogHeight = $uiDialog.length ? $uiDialog.height() : null;
        var dialogPosition = $uiDialog.length ? $uiDialog.position() : null;

        $.get(url, function (response) {
          if (typeof response !== "string" || $.trim(response) === "") {
            return;
          }

          try {
            removeTooltip($overlayDiv.find(getTooltipSelector()));
          } catch (err) {}

          $overlayDiv.empty().append(response);

          if ($uiDialog.length && dialogWidth && dialogHeight) {
            $uiDialog.css({
              width: dialogWidth,
              height: dialogHeight,
            });
            if (dialogPosition) {
              $uiDialog.css({
                top: dialogPosition.top,
                left: dialogPosition.left,
              });
            }
            $uiDialog.hide().show();
          }

          if ($overlayDiv.find(".detail_msg_ctn").length > 0 && $overlayDiv.find(".mCustomScrollbar").length === 0) {
            ogame.messages.initDetailMessages(true);
          } else {
            $(".overlayDiv ul.pagination").off("click.msgPagination");
            ogame.messages.initDetailMessages(false);
          }

          try {
            initTooltips();
          } catch (err) {}
        }).fail(function () {
          if (typeof fadeBox === "function" && typeof loca !== "undefined") {
            fadeBox(loca.LOCA_GALAXY_ERROR_OCCURED, 1);
          }
        });

        return false;
      });
  };
})();
