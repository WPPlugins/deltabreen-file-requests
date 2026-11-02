"use strict";
(() => {
  // src/view-core.ts
  var READY = "share:embed-ready";
  var HEIGHT = "share:embed-height";
  var SENT = "share:embed-sent";
  var MIN_HEIGHT = 200;
  var MAX_HEIGHT = 4e3;
  var READY_WAIT_MS = 5e3;
  var AFTER_SENT_MS = 1500;
  function clampHeight(h) {
    return Math.min(Math.max(Math.round(h) || 0, MIN_HEIGHT), MAX_HEIGHT);
  }
  function readSignal(e, frameOrigin, frameWindow) {
    if (e.origin !== frameOrigin || e.source === null || e.source !== frameWindow) return null;
    const data = e.data;
    if (typeof data !== "object" || data === null) return null;
    const type = data.type;
    if (type === READY) return { type: "ready" };
    if (type === HEIGHT) {
      const height = data.height;
      return typeof height === "number" && Number.isFinite(height) ? { type: "height", height: clampHeight(height) } : null;
    }
    if (type === SENT) return { type: "sent", complete: data.complete === true };
    return null;
  }
  function afterUrl(raw, base) {
    if (!raw) return null;
    try {
      const u = new URL(raw, base);
      return u.protocol === "https:" || u.protocol === "http:" ? u.href : null;
    } catch {
      return null;
    }
  }
  function signInHref(href, here) {
    try {
      const u = new URL(href, here);
      u.searchParams.set("redirect_to", here.split("#")[0]);
      return u.href;
    } catch {
      return href;
    }
  }
  function readMemberAnswer(status, body) {
    if (status === 401) return { kind: "signin" };
    const b = typeof body === "object" && body !== null ? body : {};
    if (status === 200) {
      const { src, page, origin } = b;
      if (typeof src === "string" && typeof page === "string" && typeof origin === "string" && /^https?:\/\/[^/]+$/.test(origin) && src.startsWith(`${origin}/embed/r/`) && page.startsWith(`${origin}/r/`)) {
        return { kind: "frame", src, page, origin };
      }
      return { kind: "error", message: null };
    }
    return { kind: "error", message: typeof b.message === "string" && b.message.trim() ? b.message : null };
  }
  function readNonce(body) {
    const nonce = typeof body === "object" && body !== null ? body.nonce : null;
    return typeof nonce === "string" && /^[0-9a-f]{6,32}$/.test(nonce) ? nonce : null;
  }
  var ID_STATES = ["none", "waiting", "in_progress", "passed", "review", "failed", "expired", "cancelled"];
  function idPart(status) {
    if (status === "in_progress") return "continue";
    if (status === "passed" || status === "review" || status === "failed") return status;
    return "start";
  }
  function readIdAnswer(status, body) {
    if (status === 401) return { kind: "signin" };
    const b = typeof body === "object" && body !== null ? body : {};
    if (status !== 200) return { kind: "error", message: typeof b.message === "string" && b.message.trim() ? b.message : null };
    if (typeof b.link === "string") {
      const ok = /^(https:\/\/[A-Za-z0-9.-]+|http:\/\/(localhost|127\.0\.0\.1))(:\d{1,5})?\/id\/[A-Za-z0-9_-]{43}$/.test(b.link);
      return ok ? { kind: "link", link: b.link } : { kind: "error", message: null };
    }
    const state = ID_STATES.find((x) => x === b.status);
    if (!state) return { kind: "error", message: null };
    return { kind: "state", status: state, finishedAt: typeof b.finished_at === "string" ? b.finished_at : null };
  }
  function readDeliveries(status, body) {
    if (status === 401) return { kind: "signin" };
    const b = typeof body === "object" && body !== null ? body : {};
    if (status !== 200) return { kind: "error", message: typeof b.message === "string" && b.message.trim() ? b.message : null };
    if (!Array.isArray(b.deliveries)) return { kind: "error", message: null };
    const items = [];
    for (const d of b.deliveries) {
      const x = typeof d === "object" && d !== null ? d : {};
      const link = typeof x.link === "string" ? x.link : "";
      if (!/^(https:\/\/[A-Za-z0-9.-]+|http:\/\/(localhost|127\.0\.0\.1))(:\d{1,5})?\/s\/[A-Za-z0-9_-]{16}\?r=[A-Za-z0-9_%-]{1,64}#[A-Za-z0-9_.-]{20,200}$/.test(link)) continue;
      const files = Array.isArray(x.files) ? x.files.flatMap((f) => typeof f === "object" && f !== null && typeof f.name === "string" ? [{ name: f.name, size: Number(f.size) || 0 }] : []) : [];
      items.push({ files, more: Math.max(0, Number(x.more) || 0), link, sent_at: typeof x.sent_at === "string" ? x.sent_at : "", expires_at: typeof x.expires_at === "string" ? x.expires_at : "" });
    }
    return { kind: "list", items };
  }
  function deliveredName(d, moreWords) {
    var _a, _b;
    const others = d.files.length - 1 + d.more;
    const first = (_b = (_a = d.files[0]) == null ? void 0 : _a.name) != null ? _b : "";
    return others > 0 ? `${first} ${moreWords.replace("%d", String(others))}` : first;
  }
  function fileSize(bytes, lang) {
    const units = ["byte", "kilobyte", "megabyte", "gigabyte", "terabyte"];
    let n = Math.max(0, bytes);
    let i = 0;
    while (n >= 1e3 && i < units.length - 1) {
      n /= 1e3;
      i++;
    }
    return new Intl.NumberFormat(lang, { style: "unit", unit: units[i], unitDisplay: i === 0 ? "long" : "short", maximumFractionDigits: i === 0 || n >= 10 ? 0 : 1 }).format(n);
  }
  function deliveredDetails(d, words, lang) {
    const day = (iso) => new Date(iso).toLocaleDateString(lang, { dateStyle: "long" });
    const out = [];
    if (d.sent_at && !Number.isNaN(Date.parse(d.sent_at))) out.push(words.sent.replace("%s", day(d.sent_at)));
    if (d.more === 0 && d.files.length > 0) out.push(fileSize(d.files.reduce((n, f) => n + f.size, 0), lang));
    if (d.expires_at && !Number.isNaN(Date.parse(d.expires_at))) out.push(words.until.replace("%s", day(d.expires_at)));
    return out;
  }

  // src/view.ts
  function wire(box) {
    const frame = box.querySelector("iframe.deltabreen-share-frame");
    if (!frame) return;
    const fallback = box.querySelector(".deltabreen-share-fallback");
    let ready = false;
    window.addEventListener("message", (e) => {
      var _a;
      const signal = readSignal(e, (_a = box.dataset.origin) != null ? _a : "", frame.contentWindow);
      if (!signal) return;
      if (signal.type === "ready") {
        ready = true;
        if (fallback) fallback.hidden = true;
      } else if (signal.type === "height") {
        frame.style.height = `${signal.height}px`;
      } else {
        box.dispatchEvent(new CustomEvent("deltabreen-share:sent", { bubbles: true, detail: { complete: signal.complete } }));
        const after = afterUrl(box.dataset.redirect, window.location.href);
        if (signal.complete && after) window.setTimeout(() => window.location.assign(after), AFTER_SENT_MS);
      }
    });
    frame.addEventListener("load", () => {
      if (!frame.getAttribute("src")) return;
      window.setTimeout(() => {
        if (!ready && fallback) fallback.hidden = false;
      }, READY_WAIT_MS);
    });
    const load = box.querySelector(".deltabreen-share-load");
    const src = frame.dataset.src;
    if (load && src) {
      load.addEventListener("click", (e) => {
        var _a;
        e.preventDefault();
        frame.src = src;
        frame.hidden = false;
        (_a = load.closest(".deltabreen-share-start")) == null ? void 0 : _a.remove();
      });
    }
  }
  async function member(box) {
    var _a;
    const frame = box.querySelector("iframe.deltabreen-share-frame");
    const signin = box.querySelector(".deltabreen-share-signin");
    const error = box.querySelector(".deltabreen-share-error");
    const { nonce: nonceUrl, rest, theme } = box.dataset;
    if (!frame || !nonceUrl || !rest) return;
    const fail = (message) => {
      if (!error) return;
      if (message) error.textContent = message;
      error.hidden = false;
    };
    try {
      const nonce = await nonceFrom(nonceUrl);
      if (!nonce) {
        if (signin) signin.hidden = false;
        return;
      }
      const r = await fetch(rest, { method: "POST", credentials: "same-origin", headers: { "Content-Type": "application/json", "X-WP-Nonce": nonce }, body: JSON.stringify({ theme: theme != null ? theme : "light" }) });
      const answer = readMemberAnswer(r.status, await r.json().catch(() => null));
      if (answer.kind === "signin") {
        if (signin) signin.hidden = false;
      } else if (answer.kind === "error") {
        fail(answer.message);
      } else {
        box.dataset.origin = answer.origin;
        (_a = box.querySelector(".deltabreen-share-fallback a")) == null ? void 0 : _a.setAttribute("href", answer.page);
        frame.src = answer.src;
        frame.hidden = false;
      }
    } catch {
      fail(null);
    }
  }
  async function nonceFrom(url) {
    const n = await fetch(url, { credentials: "same-origin" });
    return readNonce(n.ok ? await n.json().catch(() => null) : null);
  }
  async function idCheck(box) {
    const { nonce: nonceUrl, rest } = box.dataset;
    const show = (part) => {
      const el = box.querySelector(`.deltabreen-share-${part}`);
      if (el) el.hidden = false;
    };
    const fail = (message) => {
      const error = box.querySelector(".deltabreen-share-error");
      if (!error) return;
      if (message) error.textContent = message;
      error.hidden = false;
    };
    if (!nonceUrl || !rest) return;
    try {
      const nonce = await nonceFrom(nonceUrl);
      if (!nonce) return show("signin");
      const ask = async (path) => {
        const r = await fetch(rest + path, { method: "POST", credentials: "same-origin", headers: { "Content-Type": "application/json", "X-WP-Nonce": nonce }, body: "{}" });
        return readIdAnswer(r.status, await r.json().catch(() => null));
      };
      const answer = await ask("");
      if (answer.kind === "signin") return show("signin");
      if (answer.kind !== "state") return fail(answer.kind === "error" ? answer.message : null);
      const part = idPart(answer.status);
      if (part === "passed" && answer.finishedAt) {
        const at = box.querySelector(".deltabreen-share-id-passed time");
        if (at) {
          at.setAttribute("datetime", answer.finishedAt);
          at.textContent = new Date(answer.finishedAt).toLocaleDateString(document.documentElement.lang || void 0, { dateStyle: "long" });
        }
      }
      show(`id-${part}`);
      box.querySelectorAll(".deltabreen-share-id-go").forEach((button) => {
        button.addEventListener("click", () => {
          button.disabled = true;
          void ask("/start").then((started) => {
            if (started.kind === "link") window.location.assign(started.link);
            else if (started.kind === "signin") show("signin");
            else {
              fail(started.kind === "error" ? started.message : null);
              button.disabled = false;
            }
          }, () => {
            fail(null);
            button.disabled = false;
          });
        });
      });
    } catch {
      fail(null);
    }
  }
  async function documents(box) {
    const { nonce: nonceUrl, rest, more = "and %d more", until = "Open until %s", sent = "Sent %s" } = box.dataset;
    const lang = document.documentElement.lang || void 0;
    const show = (part) => {
      const el = box.querySelector(`.deltabreen-share-${part}`);
      if (el) el.hidden = false;
    };
    if (!nonceUrl || !rest) return;
    try {
      const nonce = await nonceFrom(nonceUrl);
      if (!nonce) return show("signin");
      const r = await fetch(rest, { method: "POST", credentials: "same-origin", headers: { "Content-Type": "application/json", "X-WP-Nonce": nonce }, body: "{}" });
      const answer = readDeliveries(r.status, await r.json().catch(() => null));
      if (answer.kind === "signin") return show("signin");
      if (answer.kind === "error") {
        const error = box.querySelector(".deltabreen-share-error");
        if (error && answer.message) error.textContent = answer.message;
        return show("error");
      }
      if (answer.items.length === 0) return show("empty");
      const list = box.querySelector(".deltabreen-share-list");
      if (!list) return;
      for (const d of answer.items) {
        const li = document.createElement("li");
        const a = document.createElement("a");
        a.href = d.link;
        a.target = "_blank";
        a.rel = "noopener";
        a.textContent = deliveredName(d, more);
        li.append(a);
        const details = deliveredDetails(d, { sent, until }, lang);
        if (details.length) {
          const tail = document.createElement("span");
          tail.className = "deltabreen-share-details";
          tail.textContent = ` \xB7 ${details.join(" \xB7 ")}`;
          li.append(tail);
        }
        list.append(li);
      }
      list.hidden = false;
      show("note-open");
    } catch {
      show("error");
    }
  }
  function start(box) {
    if (box.dataset.deltabreenStarted) return;
    box.dataset.deltabreenStarted = "1";
    box.querySelectorAll(".deltabreen-share-signin a").forEach((a) => {
      a.href = signInHref(a.href, window.location.href);
    });
    if (box.classList.contains("deltabreen-share-deliveries")) return void documents(box);
    if (box.classList.contains("deltabreen-share-id")) return void idCheck(box);
    wire(box);
    if (box.classList.contains("deltabreen-share-member")) void member(box);
  }
  document.querySelectorAll(".deltabreen-share").forEach(start);
  new MutationObserver((changes) => {
    for (const change of changes) {
      change.addedNodes.forEach((node) => {
        if (!(node instanceof HTMLElement)) return;
        if (node.matches(".deltabreen-share")) start(node);
        node.querySelectorAll(".deltabreen-share").forEach(start);
      });
    }
  }).observe(document.body, { childList: true, subtree: true });
})();
