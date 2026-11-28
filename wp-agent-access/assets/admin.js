(function () {
  function copyText(text) {
    if (navigator.clipboard && navigator.clipboard.writeText) {
      return navigator.clipboard.writeText(text);
    }
    return new Promise(function (resolve, reject) {
      var area = document.createElement("textarea");
      area.value = text;
      area.setAttribute("readonly", "");
      area.style.position = "absolute";
      area.style.left = "-9999px";
      document.body.appendChild(area);
      area.select();
      try {
        document.execCommand("copy");
        resolve();
      } catch (e) {
        reject(e);
      } finally {
        document.body.removeChild(area);
      }
    });
  }

  function bindCopy(buttonId, getText) {
    var btn = document.getElementById(buttonId);
    if (!btn) {
      return;
    }
    btn.addEventListener("click", function () {
      var text = getText();
      if (!text) {
        return;
      }
      copyText(text)
        .then(function () {
          var label = (window.wpaaAdmin && wpaaAdmin.copied) || "Copied!";
          var old = btn.textContent;
          btn.textContent = label;
          setTimeout(function () {
            btn.textContent = old;
          }, 1500);
        })
        .catch(function () {
          window.alert((window.wpaaAdmin && wpaaAdmin.copyFailed) || "Copy failed");
        });
    });
  }

  bindCopy("wpaa-copy-key", function () {
    var el = document.getElementById("wpaa-api-key");
    return el ? el.getAttribute("data-full") || el.textContent : "";
  });

  bindCopy("wpaa-copy-rest", function () {
    var el = document.getElementById("wpaa-rest-base");
    return el ? el.textContent.trim() : "";
  });
})();
