"use strict";
(() => {
  // src/admin.ts
  var status = document.getElementById("deltabreen-share-copied");
  document.querySelectorAll("button.deltabreen-share-copy").forEach((button) => {
    var _a;
    const words = (_a = button.textContent) != null ? _a : "";
    button.hidden = false;
    button.addEventListener("click", () => {
      var _a2;
      void navigator.clipboard.writeText((_a2 = button.dataset.copy) != null ? _a2 : "").then(
        () => {
          var _a3;
          const done = (_a3 = button.dataset.done) != null ? _a3 : words;
          button.textContent = done;
          if (status) status.textContent = done;
          window.setTimeout(() => {
            button.textContent = words;
            if (status) status.textContent = "";
          }, 2e3);
        },
        () => {
          var _a3;
          const code = button.previousElementSibling;
          if (code) (_a3 = window.getSelection()) == null ? void 0 : _a3.selectAllChildren(code);
        }
      );
    });
  });
})();
