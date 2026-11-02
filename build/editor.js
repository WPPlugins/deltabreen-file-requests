"use strict";
(() => {
  var __create = Object.create;
  var __defProp = Object.defineProperty;
  var __getOwnPropDesc = Object.getOwnPropertyDescriptor;
  var __getOwnPropNames = Object.getOwnPropertyNames;
  var __getProtoOf = Object.getPrototypeOf;
  var __hasOwnProp = Object.prototype.hasOwnProperty;
  var __commonJS = (cb, mod) => function __require() {
    try {
      return mod || (0, cb[__getOwnPropNames(cb)[0]])((mod = { exports: {} }).exports, mod), mod.exports;
    } catch (e) {
      throw mod = 0, e;
    }
  };
  var __copyProps = (to, from, except, desc) => {
    if (from && typeof from === "object" || typeof from === "function") {
      for (let key of __getOwnPropNames(from))
        if (!__hasOwnProp.call(to, key) && key !== except)
          __defProp(to, key, { get: () => from[key], enumerable: !(desc = __getOwnPropDesc(from, key)) || desc.enumerable });
    }
    return to;
  };
  var __toESM = (mod, isNodeMode, target) => (target = mod != null ? __create(__getProtoOf(mod)) : {}, __copyProps(
    // If the importer is in node compatibility mode or this is not an ESM
    // file that has been converted to a CommonJS file using a Babel-
    // compatible transform (i.e. "__esModule" has not been set), then set
    // "default" to the CommonJS "module.exports" for node compatibility.
    isNodeMode || !mod || !mod.__esModule ? __defProp(target, "default", { value: mod, enumerable: true }) : target,
    mod
  ));

  // wordpress-global:react/jsx-runtime
  var require_jsx_runtime = __commonJS({
    "wordpress-global:react/jsx-runtime"(exports, module) {
      module.exports = window.ReactJSXRuntime;
    }
  });

  // src/link.ts
  var PATTERN = /^(https?):\/\/([A-Za-z0-9.-]+|\[[0-9A-Fa-f:]+\])(?::([0-9]{1,5}))?\/(?:embed\/)?r\/([A-Za-z0-9_-]{16})#([A-Za-z0-9_-]{43})$/;
  function parseLink(raw, allowHttp) {
    const link = raw.trim();
    if (!link || link.length > 400) return null;
    const m = PATTERN.exec(link);
    if (!m) return null;
    const scheme = m[1].toLowerCase();
    const host = m[2].toLowerCase();
    const local = host === "localhost" || host === "127.0.0.1" || host === "[::1]";
    if (scheme === "http" && !(allowHttp && local)) return null;
    if (!local && (!host.includes(".") || /^[0-9.]+$/.test(host) || host.startsWith("["))) return null;
    let port = m[3] ? `:${m[3]}` : "";
    if (scheme === "https" && port === ":443" || scheme === "http" && port === ":80") port = "";
    return { origin: `${scheme}://${host}${port}`, slug: m[4], key: m[5] };
  }
  function allowUrl(base, site, slug) {
    return `${base}/app/requests?allow=${encodeURIComponent(site)}&request=${encodeURIComponent(slug)}`;
  }

  // src/editor.tsx
  var import_jsx_runtime = __toESM(require_jsx_runtime(), 1);
  var _a;
  var config = (_a = window.deltabreenShare) != null ? _a : { base: "https://share.deltabreen.eu", site: "", devHttp: false, connected: false, canManage: false };
  var { __ } = wp.i18n;
  var { useEffect, useState } = wp.element;
  var { InspectorControls, URLInput, useBlockProps } = wp.blockEditor;
  var { Button, ExternalLink, Notice, PanelBody, Placeholder, RangeControl, SelectControl, TextControl } = wp.components;
  var statusWord = (status) => status === "closed" ? __("closed", "deltabreen-file-requests") : __("paused", "deltabreen-file-requests");
  var isTheme = (v) => v === "light" || v === "dark" || v === "auto";
  var isLoad = (v) => v === "visible" || v === "click";
  function useRequests() {
    var _a2;
    const [answer, setAnswer] = useState(null);
    const [failed, setFailed] = useState(false);
    const [round, setRound] = useState(0);
    useEffect(() => {
      if (!config.connected) return;
      wp.apiFetch({ path: "/deltabreen-share/v1/requests" }).then((a) => {
        setAnswer(a);
        setFailed(false);
      }).catch(() => setFailed(true));
    }, [round]);
    return { requests: (_a2 = answer == null ? void 0 : answer.requests) != null ? _a2 : null, memberRequests: answer ? answer.blocks.member_requests : null, idChecks: answer ? answer.blocks.id_checks : null, deliveries: answer ? answer.blocks.deliveries : null, failed, reload: () => setRound((n) => n + 1) };
  }
  function useAllow(reload) {
    const [allowing, setAllowing] = useState(false);
    const [allowFailed, setAllowFailed] = useState(false);
    async function allowHere(r) {
      setAllowing(true);
      setAllowFailed(false);
      try {
        await wp.apiFetch({ path: `/deltabreen-share/v1/requests/${r.id}/allow`, method: "POST" });
        reload();
      } catch {
        setAllowFailed(true);
      } finally {
        setAllowing(false);
      }
    }
    return { allowing, allowFailed, allowHere };
  }
  function Edit({ attributes, setAttributes }) {
    var _a2, _b;
    const blockProps = useBlockProps();
    const request = parseLink(attributes.link, config.devHttp);
    const { requests, failed, reload } = useRequests();
    const chosen = (_a2 = requests == null ? void 0 : requests.find((r) => r.link === attributes.link)) != null ? _a2 : null;
    const { allowing, allowFailed, allowHere } = useAllow(reload);
    const linkField = /* @__PURE__ */ (0, import_jsx_runtime.jsx)(
      TextControl,
      {
        label: __("File request link", "deltabreen-file-requests"),
        value: attributes.link,
        placeholder: `${config.base}/r/\u2026`,
        help: attributes.link && !request ? __("Paste the link exactly as Share copies it: it ends with # and a long code.", "deltabreen-file-requests") : __("In Share, open Requests and copy the request's link.", "deltabreen-file-requests"),
        onChange: (link) => setAttributes({ link: link.trim() }),
        __nextHasNoMarginBottom: true,
        __next40pxDefaultSize: true
      }
    );
    const picker = requests && requests.length > 0 && /* @__PURE__ */ (0, import_jsx_runtime.jsx)(
      SelectControl,
      {
        label: __("File request", "deltabreen-file-requests"),
        value: (_b = chosen == null ? void 0 : chosen.id) != null ? _b : "",
        options: [{ label: __("Choose a file request", "deltabreen-file-requests"), value: "" }, ...requests.map((r) => ({ label: r.status === "active" ? r.title : `${r.title} (${statusWord(r.status)})`, value: r.id }))],
        onChange: (id) => {
          const r = requests.find((x) => x.id === id);
          if (r) setAttributes({ link: r.link });
        },
        __nextHasNoMarginBottom: true,
        __next40pxDefaultSize: true
      }
    );
    const allowed = chosen ? chosen.allowed_here ? /* @__PURE__ */ (0, import_jsx_runtime.jsx)("p", { children: __("This site may show this request.", "deltabreen-file-requests") }) : config.canManage ? /* @__PURE__ */ (0, import_jsx_runtime.jsxs)("p", { children: [
      __("Share shows a request only on the websites listed for it, and this site is not listed yet.", "deltabreen-file-requests"),
      " ",
      /* @__PURE__ */ (0, import_jsx_runtime.jsx)(Button, { variant: "secondary", isBusy: allowing, disabled: allowing, onClick: () => void allowHere(chosen), children: __("Allow this site", "deltabreen-file-requests") })
    ] }) : /* @__PURE__ */ (0, import_jsx_runtime.jsx)("p", { children: __("Share does not list this site for the request yet. Ask an administrator to allow it.", "deltabreen-file-requests") }) : request ? /* @__PURE__ */ (0, import_jsx_runtime.jsxs)("p", { children: [
      __("Share shows a request only on the websites listed for it.", "deltabreen-file-requests"),
      " ",
      /* @__PURE__ */ (0, import_jsx_runtime.jsx)(ExternalLink, { href: allowUrl(config.base, config.site, request.slug), children: __("Allow this site in Share", "deltabreen-file-requests") })
    ] }) : null;
    return /* @__PURE__ */ (0, import_jsx_runtime.jsxs)("div", { ...blockProps, children: [
      /* @__PURE__ */ (0, import_jsx_runtime.jsxs)(InspectorControls, { children: [
        /* @__PURE__ */ (0, import_jsx_runtime.jsxs)(PanelBody, { title: __("File request", "deltabreen-file-requests"), children: [
          picker,
          linkField,
          /* @__PURE__ */ (0, import_jsx_runtime.jsx)(LookControls, { theme: attributes.theme, height: attributes.height, onTheme: (theme) => setAttributes({ theme }), onHeight: (height) => setAttributes({ height }) }),
          /* @__PURE__ */ (0, import_jsx_runtime.jsx)(
            SelectControl,
            {
              label: __("Load the form", "deltabreen-file-requests"),
              value: attributes.load,
              options: [
                { label: __("When it comes into view", "deltabreen-file-requests"), value: "visible" },
                { label: __("After the visitor clicks a button", "deltabreen-file-requests"), value: "click" }
              ],
              help: attributes.load === "click" ? __("Nothing loads from Share until a visitor asks for the form.", "deltabreen-file-requests") : void 0,
              onChange: (load) => isLoad(load) && setAttributes({ load }),
              __nextHasNoMarginBottom: true,
              __next40pxDefaultSize: true
            }
          )
        ] }),
        /* @__PURE__ */ (0, import_jsx_runtime.jsx)(AfterSending, { redirect: attributes.redirect, onChange: (redirect) => setAttributes({ redirect }) })
      ] }),
      /* @__PURE__ */ (0, import_jsx_runtime.jsxs)(
        Placeholder,
        {
          icon: "upload",
          label: chosen ? chosen.title : __("Share file request", "deltabreen-file-requests"),
          instructions: request ? __("This page shows the file request below. Preview the page to see it.", "deltabreen-file-requests") : __("Visitors send you files or answers, encrypted in their browser.", "deltabreen-file-requests"),
          children: [
            failed && /* @__PURE__ */ (0, import_jsx_runtime.jsx)(Notice, { status: "warning", isDismissible: false, children: __("Share could not be reached, so the list of requests is missing. Paste a link instead.", "deltabreen-file-requests") }),
            allowFailed && /* @__PURE__ */ (0, import_jsx_runtime.jsx)(Notice, { status: "error", isDismissible: false, children: __("This site could not be allowed. Check its connection under Settings, Share.", "deltabreen-file-requests") }),
            request ? /* @__PURE__ */ (0, import_jsx_runtime.jsxs)(import_jsx_runtime.Fragment, { children: [
              /* @__PURE__ */ (0, import_jsx_runtime.jsx)("p", { children: /* @__PURE__ */ (0, import_jsx_runtime.jsx)("code", { children: `${request.origin}/r/${request.slug}` }) }),
              allowed
            ] }) : picker || linkField
          ]
        }
      )
    ] });
  }
  function AfterSending({ redirect, onChange }) {
    return /* @__PURE__ */ (0, import_jsx_runtime.jsxs)(PanelBody, { title: __("After sending", "deltabreen-file-requests"), initialOpen: redirect !== "", children: [
      /* @__PURE__ */ (0, import_jsx_runtime.jsx)(URLInput, { label: __("Go to this page", "deltabreen-file-requests"), value: redirect, onChange: (url) => onChange(url.trim()), __nextHasNoMarginBottom: true }),
      /* @__PURE__ */ (0, import_jsx_runtime.jsx)("p", { className: "components-base-control__help", children: __("A thank-you page, for instance: search for one of this site's pages or paste a link. Leave it empty to keep the form's own message. With a checklist, the visitor goes there once everything you asked for has arrived.", "deltabreen-file-requests") })
    ] });
  }
  function LookControls({ theme, height, onTheme, onHeight }) {
    return /* @__PURE__ */ (0, import_jsx_runtime.jsxs)(import_jsx_runtime.Fragment, { children: [
      /* @__PURE__ */ (0, import_jsx_runtime.jsx)(
        SelectControl,
        {
          label: __("Look", "deltabreen-file-requests"),
          value: theme,
          options: [
            { label: __("Light", "deltabreen-file-requests"), value: "light" },
            { label: __("Dark", "deltabreen-file-requests"), value: "dark" },
            { label: __("Follow the visitor's device", "deltabreen-file-requests"), value: "auto" }
          ],
          onChange: (t) => isTheme(t) && onTheme(t),
          __nextHasNoMarginBottom: true,
          __next40pxDefaultSize: true
        }
      ),
      /* @__PURE__ */ (0, import_jsx_runtime.jsx)(
        RangeControl,
        {
          label: __("Starting height, in pixels", "deltabreen-file-requests"),
          help: __("The form grows or shrinks to fit once it loads.", "deltabreen-file-requests"),
          value: height,
          min: 200,
          max: 1200,
          step: 10,
          onChange: (h) => onHeight(h != null ? h : 640),
          __nextHasNoMarginBottom: true,
          __next40pxDefaultSize: true
        }
      )
    ] });
  }
  function EditMember({ attributes, setAttributes }) {
    var _a2, _b, _c;
    const blockProps = useBlockProps();
    const { requests, memberRequests, failed, reload } = useRequests();
    const forInvited = (_a2 = requests == null ? void 0 : requests.filter((r) => r.visibility === "private")) != null ? _a2 : [];
    const chosen = (_b = forInvited.find((r) => r.id === attributes.requestId)) != null ? _b : null;
    const { allowing, allowFailed, allowHere } = useAllow(reload);
    const picker = forInvited.length > 0 && /* @__PURE__ */ (0, import_jsx_runtime.jsx)(
      SelectControl,
      {
        label: __("File request", "deltabreen-file-requests"),
        value: (_c = chosen == null ? void 0 : chosen.id) != null ? _c : "",
        options: [{ label: __("Choose a file request", "deltabreen-file-requests"), value: "" }, ...forInvited.map((r) => ({ label: r.status === "active" ? r.title : `${r.title} (${statusWord(r.status)})`, value: r.id }))],
        help: __("Only file requests for people you invite are listed.", "deltabreen-file-requests"),
        onChange: (requestId) => setAttributes({ requestId }),
        __nextHasNoMarginBottom: true,
        __next40pxDefaultSize: true
      }
    );
    const missing = !config.connected ? /* @__PURE__ */ (0, import_jsx_runtime.jsx)("p", { children: __("Connect this site to Share first, under Settings, Share.", "deltabreen-file-requests") }) : memberRequests === false ? /* @__PURE__ */ (0, import_jsx_runtime.jsx)("p", { children: __('Share has not turned this on for this site yet. In Share, under Requests, tick "Give each client signed in to this website their own place on a file request" for this site.', "deltabreen-file-requests") }) : requests && forInvited.length === 0 ? /* @__PURE__ */ (0, import_jsx_runtime.jsx)("p", { children: __("In Share, make a file request for people you invite, then choose it here.", "deltabreen-file-requests") }) : chosen && !chosen.allowed_here ? config.canManage ? /* @__PURE__ */ (0, import_jsx_runtime.jsxs)("p", { children: [
      __("Share shows a request only on the websites listed for it, and this site is not listed yet.", "deltabreen-file-requests"),
      " ",
      /* @__PURE__ */ (0, import_jsx_runtime.jsx)(Button, { variant: "secondary", isBusy: allowing, disabled: allowing, onClick: () => void allowHere(chosen), children: __("Allow this site", "deltabreen-file-requests") })
    ] }) : /* @__PURE__ */ (0, import_jsx_runtime.jsx)("p", { children: __("Share does not list this site for the request yet. Ask an administrator to allow it.", "deltabreen-file-requests") }) : null;
    return /* @__PURE__ */ (0, import_jsx_runtime.jsxs)("div", { ...blockProps, children: [
      /* @__PURE__ */ (0, import_jsx_runtime.jsxs)(InspectorControls, { children: [
        /* @__PURE__ */ (0, import_jsx_runtime.jsxs)(PanelBody, { title: __("File request", "deltabreen-file-requests"), children: [
          picker,
          /* @__PURE__ */ (0, import_jsx_runtime.jsx)(LookControls, { theme: attributes.theme, height: attributes.height, onTheme: (theme) => setAttributes({ theme }), onHeight: (height) => setAttributes({ height }) })
        ] }),
        /* @__PURE__ */ (0, import_jsx_runtime.jsx)(AfterSending, { redirect: attributes.redirect, onChange: (redirect) => setAttributes({ redirect }) })
      ] }),
      /* @__PURE__ */ (0, import_jsx_runtime.jsxs)(
        Placeholder,
        {
          icon: "id",
          label: chosen ? chosen.title : __("Share client's file request", "deltabreen-file-requests"),
          instructions: __("Each client signed in to this site gets their own place on the request, with no code to type. Visitors who are not signed in see a link to sign in.", "deltabreen-file-requests"),
          children: [
            failed && /* @__PURE__ */ (0, import_jsx_runtime.jsx)(Notice, { status: "warning", isDismissible: false, children: __("Share could not be reached, so the list of requests is missing. Try again in a moment.", "deltabreen-file-requests") }),
            allowFailed && /* @__PURE__ */ (0, import_jsx_runtime.jsx)(Notice, { status: "error", isDismissible: false, children: __("This site could not be allowed. Check its connection under Settings, Share.", "deltabreen-file-requests") }),
            missing != null ? missing : chosen ? /* @__PURE__ */ (0, import_jsx_runtime.jsx)("p", { children: __("Preview the page while signed in to see the form.", "deltabreen-file-requests") }) : picker
          ]
        }
      )
    ] });
  }
  function EditIdCheck() {
    const blockProps = useBlockProps();
    const { idChecks, failed } = useRequests();
    const missing = !config.connected ? /* @__PURE__ */ (0, import_jsx_runtime.jsx)("p", { children: __("Connect this site to Share first, under Settings, Share.", "deltabreen-file-requests") }) : idChecks === false ? /* @__PURE__ */ (0, import_jsx_runtime.jsx)("p", { children: __('Share has not turned ID checks on for this site yet. In Share, under Requests, tick "Let clients signed in to this website start an ID check" for this site, and choose what each check covers.', "deltabreen-file-requests") }) : null;
    return /* @__PURE__ */ (0, import_jsx_runtime.jsx)("div", { ...blockProps, children: /* @__PURE__ */ (0, import_jsx_runtime.jsxs)(
      Placeholder,
      {
        icon: "id-alt",
        label: __("Share ID check", "deltabreen-file-requests"),
        instructions: __("Clients signed in to this site start an ID check here and see where it stands. Visitors who are not signed in see a link to sign in. What the check covers is chosen in Share.", "deltabreen-file-requests"),
        children: [
          failed && /* @__PURE__ */ (0, import_jsx_runtime.jsx)(Notice, { status: "warning", isDismissible: false, children: __("Share could not be reached. Try again in a moment.", "deltabreen-file-requests") }),
          missing != null ? missing : idChecks ? /* @__PURE__ */ (0, import_jsx_runtime.jsx)("p", { children: __("Preview the page while signed in to see it.", "deltabreen-file-requests") }) : null
        ]
      }
    ) });
  }
  function EditDeliveries() {
    const blockProps = useBlockProps();
    const { deliveries, failed } = useRequests();
    const missing = !config.connected ? /* @__PURE__ */ (0, import_jsx_runtime.jsx)("p", { children: __("Connect this site to Share first, under Settings, Share.", "deltabreen-file-requests") }) : deliveries === false ? /* @__PURE__ */ (0, import_jsx_runtime.jsx)("p", { children: __(`Share has not turned this on for this site yet. In Share, under Requests, tick "Show files you send in clients' portals on this website" for this site, and compare the security code Settings, Share shows here.`, "deltabreen-file-requests") }) : null;
    return /* @__PURE__ */ (0, import_jsx_runtime.jsx)("div", { ...blockProps, children: /* @__PURE__ */ (0, import_jsx_runtime.jsxs)(
      Placeholder,
      {
        icon: "media-document",
        label: __("Share documents for a client", "deltabreen-file-requests"),
        instructions: __("Clients signed in to this site see the files you sent them through Share, and open each after confirming their email. Visitors who are not signed in see a link to sign in.", "deltabreen-file-requests"),
        children: [
          failed && /* @__PURE__ */ (0, import_jsx_runtime.jsx)(Notice, { status: "warning", isDismissible: false, children: __("Share could not be reached. Try again in a moment.", "deltabreen-file-requests") }),
          missing != null ? missing : deliveries ? /* @__PURE__ */ (0, import_jsx_runtime.jsx)("p", { children: __("In Share, send a file and choose to show it in their portal on this site. Preview the page while signed in as them to see it.", "deltabreen-file-requests") }) : null
        ]
      }
    ) });
  }
  var named = (s, name) => {
    var _a2;
    return (_a2 = s.named[name]) != null ? _a2 : "";
  };
  var lookFrom = {
    theme: { type: "string", shortcode: (s) => isTheme(named(s, "theme")) ? named(s, "theme") : "light" },
    height: { type: "number", shortcode: (s) => Number(named(s, "height")) || 640 },
    redirect: { type: "string", shortcode: (s) => named(s, "redirect") }
  };
  wp.blocks.registerBlockType("deltabreen/file-request", {
    edit: Edit,
    save: () => null,
    transforms: {
      from: [
        {
          type: "shortcode",
          tag: "deltabreen_file_request",
          attributes: { ...lookFrom, link: { type: "string", shortcode: (s) => named(s, "link") }, load: { type: "string", shortcode: (s) => named(s, "load") === "click" ? "click" : "visible" } }
        },
        {
          // Ahead of WordPress's own embed, which would try the link as a video and fail.
          type: "raw",
          priority: 5,
          isMatch: (node) => {
            var _a2;
            return node.nodeName === "P" && parseLink((_a2 = node.textContent) != null ? _a2 : "", config.devHttp) !== null;
          },
          transform: (node) => {
            var _a2;
            return wp.blocks.createBlock("deltabreen/file-request", { link: ((_a2 = node.textContent) != null ? _a2 : "").trim() });
          }
        }
      ]
    }
  });
  wp.blocks.registerBlockType("deltabreen/member-request", {
    edit: EditMember,
    save: () => null,
    transforms: { from: [{ type: "shortcode", tag: "deltabreen_client_request", attributes: { ...lookFrom, requestId: { type: "string", shortcode: (s) => named(s, "id").toLowerCase() } } }] }
  });
  wp.blocks.registerBlockType("deltabreen/id-check", { edit: EditIdCheck, save: () => null, transforms: { from: [{ type: "shortcode", tag: "deltabreen_id_check", attributes: {} }] } });
  wp.blocks.registerBlockType("deltabreen/deliveries", { edit: EditDeliveries, save: () => null, transforms: { from: [{ type: "shortcode", tag: "deltabreen_documents", attributes: {} }] } });
})();
