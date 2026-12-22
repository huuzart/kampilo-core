import assert from "node:assert/strict";
import { spawnSync } from "node:child_process";
import fs from "node:fs";
import { createRequire } from "node:module";
import path from "node:path";
import { pathToFileURL } from "node:url";
import test from "node:test";

const root = path.resolve(import.meta.dirname, "../..");
const uiRequire = createRequire(path.join(root, "packages/ui/package.json"));
const appRequire = createRequire(path.join(root, "apps/core/package.json"));
const ts = uiRequire("typescript");
const lucide = await import(
  pathToFileURL(
    path.join(
      path.dirname(uiRequire.resolve("lucide-react/package.json")),
      "dist/esm/lucide-react.js",
    ),
  ).href
);
const React = uiRequire("react");
const { renderToStaticMarkup } = appRequire("react-dom/server");
const { JSDOM } = uiRequire("jsdom");
const dom = new JSDOM("<!doctype html><html><body></body></html>", {
  pretendToBeVisual: true,
  url: "https://kampilo.test/",
});
for (const key of [
  "window",
  "document",
  "navigator",
  "HTMLElement",
  "HTMLButtonElement",
  "HTMLFormElement",
  "HTMLInputElement",
  "HTMLSelectElement",
  "HTMLOptionElement",
  "Element",
  "DocumentFragment",
  "CustomEvent",
  "PointerEvent",
  "Node",
  "NodeFilter",
  "MutationObserver",
  "DOMParser",
  "getComputedStyle",
  "Event",
  "SubmitEvent",
  "KeyboardEvent",
  "MouseEvent",
  "Range",
])
  Object.defineProperty(globalThis, key, { value: dom.window[key], configurable: true });
globalThis.requestAnimationFrame = dom.window.requestAnimationFrame.bind(dom.window);
globalThis.cancelAnimationFrame = dom.window.cancelAnimationFrame.bind(dom.window);
globalThis.IS_REACT_ACT_ENVIRONMENT = true;
globalThis.ClipboardEvent =
  dom.window.ClipboardEvent ?? class ClipboardEvent extends dom.window.Event {};
// jsdom has no layout engine; geometry is fixed only for selection scrolling.
dom.window.Range.prototype.getClientRects = () => [new dom.window.DOMRect(0, 0, 1, 1)];
dom.window.Range.prototype.getBoundingClientRect = () => new dom.window.DOMRect(0, 0, 1, 1);
dom.window.HTMLElement.prototype.scrollIntoView = () => {};
dom.window.scrollBy = () => {};
const { createRoot } = appRequire("react-dom/client");
const cache = new Map();
function loadUi(relative) {
  const filename = path.resolve(root, "packages/ui/src", relative);
  if (cache.has(filename)) return cache.get(filename);
  const compiled = ts.transpileModule(fs.readFileSync(filename, "utf8"), {
    compilerOptions: {
      jsx: ts.JsxEmit.ReactJSX,
      module: ts.ModuleKind.CommonJS,
      target: ts.ScriptTarget.ES2022,
      esModuleInterop: true,
    },
  }).outputText;
  const module = { exports: {} };
  cache.set(filename, module.exports);
  const localRequire = (name) => {
    if (name === "lucide-react") return lucide;
    if (name.startsWith(".")) {
      const resolved = path.resolve(path.dirname(filename), name);
      const actual = [".ts", ".tsx"]
        .map((extension) => resolved + extension)
        .find((candidate) => fs.existsSync(candidate));
      if (actual) return loadUi(path.relative(path.join(root, "packages/ui/src"), actual));
    }
    return uiRequire(name);
  };
  new Function("require", "module", "exports", compiled)(localRequire, module, module.exports);
  cache.set(filename, module.exports);
  return module.exports;
}
const policy = loadUi("lib/rich-text.ts");
const { richTextExtensions, cleanRichTextPaste } = loadUi("lib/rich-text-extensions.ts");
const { MultilineField } = loadUi("components/multiline-field.tsx");
const { RichTextEditor } = loadUi("components/rich-text-editor.tsx");
const { RichTextViewer } = loadUi("components/rich-text-viewer.tsx");
const { Editor } = uiRequire("@tiptap/core");
const php = process.env.KAMPILO_TEST_PHP_BINARY ?? "php";
function server(value, profile = "standard") {
  const code =
    '$input=json_decode(stream_get_contents(STDIN),true,512,JSON_THROW_ON_ERROR);foreach(["RichTextFailure","RichTextLimits","RichTextDocument"]as$name)require $input["root"]."/packages/core-contracts/src/RichText/".$name.".php";$doc=\\Kampilo\\Contracts\\RichText\\RichTextDocument::fromEnvelope($input["value"],$input["profile"]);echo json_encode(["value"=>$doc->toEnvelope(),"text"=>$doc->toPlainText(),"html"=>$doc->toHtml()],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);';
  const result = spawnSync(php, ["-r", code], {
    cwd: root,
    input: JSON.stringify({ root: root.replaceAll("\\", "/"), value, profile }),
    encoding: "utf8",
    windowsHide: true,
  });
  assert.equal(result.status, 0, result.stderr || result.stdout);
  return JSON.parse(result.stdout);
}
async function mount(component, props = {}, form = false) {
  const container = document.createElement("div");
  document.body.append(container);
  const reactRoot = createRoot(container);
  const render = async (next = props) => {
    await React.act(async () => {
      reactRoot.render(
        form
          ? React.createElement("form", {}, React.createElement(component, next))
          : React.createElement(component, next),
      );
      await new Promise((resolve) => setTimeout(resolve, 20));
    });
  };
  await render();
  return {
    container,
    render,
    editor: () => container.querySelector(".tiptap")?.editor,
    async dispose() {
      await React.act(async () => reactRoot.unmount());
      container.remove();
    },
  };
}

function ribbonTab(view, label) {
  return [...view.container.querySelectorAll("[role=tab]")].find(
    (tab) => tab.textContent.trim() === label,
  );
}
function ribbonCommand(view, label) {
  const button = [...view.container.querySelectorAll("button[aria-label]")].find(
    (button) => button.getAttribute("aria-label") === label,
  );
  assert.ok(button, `The real editor must expose ${label}`);
  return button;
}
async function interact(action) {
  await React.act(async () => {
    action();
    await new Promise((resolve) => setTimeout(resolve, 20));
  });
}
async function click(element) {
  assert.ok(element, "The requested real UI control must be mounted");
  await interact(() => {
    element.focus();
    element.click();
  });
}
async function key(element, value) {
  const event = new KeyboardEvent("keydown", { key: value, bubbles: true, cancelable: true });
  await interact(() => {
    element.focus();
    element.dispatchEvent(event);
  });
  return event;
}

test("new multiline defaults to BASIC WYSIWYG; explicit plain remains a native string textarea", () => {
  const rich = renderToStaticMarkup(
    React.createElement(MultilineField, { name: "description", label: "Beschrijving" }),
  );
  assert.match(rich, /data-slot="rich-text-editor"/);
  assert.match(rich, /data-profile="basic"/);
  assert.doesNotMatch(rich, /<textarea/);
  const plain = renderToStaticMarkup(
    React.createElement(MultilineField, {
      richText: false,
      name: "internal_note",
      value: "één\n二",
      label: "Notitie",
      error: "Te lang",
      onChange() {},
    }),
  );
  assert.match(plain, /<textarea/);
  assert.match(plain, /één\n二/);
  assert.match(plain, /aria-invalid="true"/);
  assert.match(plain, /role="alert"/);
  assert.doesNotMatch(plain, /rich-text-editor/);
});

test("plain fields reject malformed dynamic JSON values at runtime without coercion or form submission", async () => {
  for (const key of ["value", "defaultValue"]) {
    const view = await mount(
      MultilineField,
      { richText: false, name: "plain", [key]: policy.emptyRichText() },
      true,
    );
    try {
      const textarea = view.container.querySelector("textarea");
      assert.equal(textarea.value, "");
      assert.equal(textarea.disabled, true);
      assert.doesNotMatch(view.container.textContent, /\[object Object\]/);
      assert.match(
        view.container.querySelector("[role=alert]").textContent,
        /Rich-text-JSON is niet toegelaten/,
      );
      let submitted = false;
      const form = view.container.querySelector("form");
      form.addEventListener("submit", () => {
        submitted = true;
      });
      const event = new SubmitEvent("submit", { bubbles: true, cancelable: true });
      await React.act(async () => form.dispatchEvent(event));
      assert.equal(event.defaultPrevented, true);
      assert.equal(submitted, false);
    } finally {
      await view.dispose();
    }
  }
});

test("Unicode, empty lines, structured JSON and plain text agree with the PHP contract", () => {
  for (const text of ["", "Welkom op kamp! 🌻", "één\r\n\r\n二\n"]) {
    const value = policy.plainTextToRichText(text);
    assert.deepEqual(policy.validateRichText(JSON.parse(JSON.stringify(value)), "basic"), value);
    assert.equal(policy.richTextToPlainText(value), text.replace(/\r\n?/g, "\n"));
    assert.equal(server(value, "basic").text, policy.richTextToPlainText(value));
  }
  const empty = { content: { type: "doc", content: [] }, schemaVersion: 1 };
  assert.deepEqual(policy.validateRichText(empty), policy.emptyRichText());
  assert.deepEqual(server(empty).value, policy.emptyRichText());
  const embeddedBreaks = policy.plainTextToRichText("placeholder");
  embeddedBreaks.content.content[0].content[0].text = "één\r\n二\rdrie";
  assert.equal(policy.richTextToPlainText(embeddedBreaks), server(embeddedBreaks).text);
  const blankLines = renderToStaticMarkup(
    React.createElement(RichTextViewer, { content: policy.plainTextToRichText("één\n\n") }),
  );
  assert.match(blankLines, /<p><br\/><\/p><p><br\/><\/p>/);
});

test("the public field types reject rich JSON in plain fields and strings in rich fields", () => {
  const filename = path.join(root, "packages/ui/src/rich-text-type-contract-fixture.tsx");
  const source = `import { MultilineField } from './components/multiline-field';
import { emptyRichText } from './lib/rich-text';
const rich = emptyRichText();
const validRich = <MultilineField value={rich} onChange={value => value.schemaVersion} />;
const validPlain = <MultilineField richText={false} value="plain" onChange={event => event.target.value} />;
// @ts-expect-error Plain storage must never receive a rich document.
const invalidPlain = <MultilineField richText={false} value={rich} />;
// @ts-expect-error Rich storage must never receive a plain string.
const invalidRich = <MultilineField value="plain" />;
void [validRich, validPlain, invalidPlain, invalidRich];`;
  const options = {
    strict: true,
    noEmit: true,
    jsx: ts.JsxEmit.ReactJSX,
    target: ts.ScriptTarget.ES2022,
    module: ts.ModuleKind.ESNext,
    moduleResolution: ts.ModuleResolutionKind.Bundler,
    skipLibCheck: true,
    esModuleInterop: true,
  };
  const host = ts.createCompilerHost(options);
  const originalSource = host.getSourceFile.bind(host);
  host.getSourceFile = (file, languageVersion, onError, shouldCreateNewSourceFile) =>
    path.normalize(file) === path.normalize(filename)
      ? ts.createSourceFile(file, source, languageVersion, true, ts.ScriptKind.TSX)
      : originalSource(file, languageVersion, onError, shouldCreateNewSourceFile);
  const diagnostics = ts.getPreEmitDiagnostics(ts.createProgram([filename], options, host));
  assert.deepEqual(
    diagnostics.map((diagnostic) => ts.flattenDiagnosticMessageText(diagnostic.messageText, "\n")),
    [],
  );
});

test("all three profiles use real Tiptap schemas and emit PHP-valid canonical documents", () => {
  for (const profile of ["basic", "standard", "advanced"]) {
    const element = document.createElement("div");
    const editor = new Editor({
      element,
      extensions: richTextExtensions(profile, "Schrijf…"),
      content: policy.emptyRichText().content,
    });
    editor.commands.insertContent(
      '<p><strong>één</strong> <em>twee</em> <u>drie</u> <a href="https://example.org/">link</a></p><ul><li><p>lijst</p></li></ul>',
    );
    if (profile !== "basic") {
      editor.commands.insertContent("<h2>Titel</h2><blockquote><p>Citaat</p></blockquote><hr>");
      editor.commands.insertTable({ rows: 2, cols: 2, withHeaderRow: true });
      editor.commands.setTextAlign("center");
    }
    const value = policy.canonicalizeEditorDocument(editor.getJSON());
    const result = server(value, profile);
    assert.match(result.text, /één/);
    assert.doesNotMatch(JSON.stringify(value), /"target"|"rel"|"class"|"align"|null/);
    assert.equal(editor.schema.nodes.image, undefined);
    assert.equal(!!editor.schema.nodes.table, profile !== "basic");
    assert.deepEqual(policy.validateRichText(result.value, profile), result.value);
    editor.destroy();
  }
});

test("real Word/HTML paste keeps allowed text/list/table formatting and removes active content", () => {
  const editor = new Editor({
    element: document.createElement("div"),
    extensions: richTextExtensions("standard", ""),
    content: policy.emptyRichText().content,
    editorProps: { transformPastedHTML: cleanRichTextPaste },
  });
  editor.view.pasteHTML(
    '<html><body><p class="MsoNormal" onclick="alert(1)" style="background:url(https://tracker.invalid)"><strong>Word é</strong><a href="javascript:alert(1)">unsafe</a><img src="https://tracker.invalid/pixel"><script>alert(1)</script></p><ul><li><p>item</p><ul><li><p>nested</p></li></ul></li></ul><table><tr><td><p>cel</p></td><td><p>二</p></td></tr></table></body></html>',
  );
  const value = policy.canonicalizeEditorDocument(editor.getJSON());
  const rendered = server(value);
  assert.match(rendered.html, /<strong>Word é<\/strong>/);
  assert.match(rendered.text, /nested/);
  assert.match(rendered.html, /<table/);
  assert.doesNotMatch(rendered.html, /script|javascript:|tracker|onclick|MsoNormal/);
  editor.destroy();
});

test("style-only Word paste preserves BASIC marks and finite alignment while removing arbitrary CSS", () => {
  const html =
    '<p><span style="font-weight:700;font-style:italic;text-decoration:underline;background-image:url(https://tracker.invalid/style);color:red;font-family:untrusted">Stijl é</span></p><p style="text-align:center;background:url(https://tracker.invalid/style);color:expression(alert(1))">Midden</p>';
  for (const profile of ["basic", "standard"]) {
    const editor = new Editor({
      element: document.createElement("div"),
      extensions: richTextExtensions(profile, ""),
      content: policy.emptyRichText().content,
      editorProps: { transformPastedHTML: cleanRichTextPaste },
    });
    editor.view.pasteHTML(html);
    const value = policy.canonicalizeEditorDocument(editor.getJSON());
    const first = value.content.content[0].content[0];
    assert.equal(first.text, "Stijl é");
    assert.deepEqual(first.marks.map((mark) => mark.type).sort(), ["bold", "italic", "underline"]);
    const rendered = server(value, profile);
    assert.match(rendered.text, /Stijl é/);
    assert.doesNotMatch(rendered.html, /tracker|url\(|background|color:|expression|font-family/);
    assert.equal(
      value.content.content[1].attrs?.textAlign,
      profile === "standard" ? "center" : undefined,
    );
    editor.destroy();
  }
});

test("advanced merged table rows roundtrip with PHP and malformed grids fail closed", () => {
  const editor = new Editor({
    element: document.createElement("div"),
    extensions: richTextExtensions("advanced", ""),
    content: policy.emptyRichText().content,
  });
  editor.commands.insertTable({ rows: 2, cols: 2, withHeaderRow: false });
  const cells = [];
  editor.state.doc.descendants((node, position) => {
    if (node.type.name === "tableCell") cells.push(position);
  });
  editor.commands.setCellSelection({ anchorCell: cells[0], headCell: cells[3] });
  assert.equal(editor.commands.mergeCells(), true);
  const value = policy.canonicalizeEditorDocument(editor.getJSON());
  const result = server(value, "advanced");
  assert.match(result.html, /rowspan="2"/);
  assert.match(result.html, /colspan="2"/);
  assert.deepEqual(policy.validateRichText(result.value, "advanced"), result.value);
  const broken = structuredClone(value);
  const table = broken.content.content.find((node) => node.type === "table");
  table.content[0].content[0].attrs.rowspan = 3;
  assert.throws(() => policy.validateRichText(broken, "advanced"));
  editor.destroy();
});

test("viewer escapes text, validates nodes/attributes and rejects dangerous links before rendering", () => {
  const malicious = policy.plainTextToRichText("<script>alert(1)</script>");
  const html = renderToStaticMarkup(React.createElement(RichTextViewer, { content: malicious }));
  assert.match(html, /&lt;script&gt;/);
  assert.doesNotMatch(html, /<script/);
  const syntheticUserInfo = ["synthetic-user", "synthetic-password"].join(":");
  for (const href of [
    "javascript:alert(1)",
    "data:text/html,x",
    `https://${syntheticUserInfo}@example.org`,
    "https://example.org/%0a",
    "https:\\example.org",
    "mailto:a@example.org?body=x",
    " https://example.org",
  ])
    assert.equal(policy.isSafeRichTextHref(href), false, href);
  for (const mutate of [
    (value) => value.content.content.push({ type: "image", attrs: { src: "x" } }),
    (value) => (value.content.content[0].attrs = { onclick: "x" }),
    (value) => (value.schemaVersion = 2),
    (value) =>
      (value.content.content[0].content[0].marks = [
        { type: "link", attrs: { href: "javascript:x" } },
      ]),
  ]) {
    const invalid = structuredClone(malicious);
    mutate(invalid);
    assert.throws(() => policy.validateRichText(invalid));
    assert.match(
      renderToStaticMarkup(React.createElement(RichTextViewer, { content: invalid })),
      /kan niet veilig worden weergegeven/,
    );
  }
  assert.throws(() => policy.richTextFeatures("basic", ["table"]));
});

test("controlled echoes/late autosave preserve caret and undo; resetKey explicitly replaces content", async () => {
  const changes = [];
  const initial = policy.plainTextToRichText("start");
  const props = {
    value: initial,
    onChange: (value) => changes.push(value),
    resetKey: "record-1",
    name: "description",
  };
  const view = await mount(RichTextEditor, props);
  try {
    const editor = view.editor();
    await React.act(async () => {
      editor.commands.setTextSelection(3);
      editor.commands.insertContent("é");
    });
    const first = changes.at(-1);
    const position = editor.state.selection.from;
    await view.render({ ...props, value: structuredClone(first) });
    assert.equal(editor.state.selection.from, position);
    await React.act(async () => editor.commands.insertContent("二"));
    const latest = changes.at(-1);
    const latestPosition = editor.state.selection.from;
    await view.render({ ...props, value: first });
    assert.deepEqual(policy.canonicalizeEditorDocument(editor.getJSON()), latest);
    assert.equal(editor.state.selection.from, latestPosition);
    assert.equal(editor.can().undo(), true);
    await React.act(async () => {
      for (let index = 0; index < 120; index++) editor.commands.insertContent("x");
    });
    const afterManyEdits = policy.canonicalizeEditorDocument(editor.getJSON());
    await view.render({ ...props, value: first });
    assert.deepEqual(policy.canonicalizeEditorDocument(editor.getJSON()), afterManyEdits);
    assert.equal(
      JSON.parse(view.container.querySelector("input[type=hidden]").value).schemaVersion,
      1,
    );
    await view.render({
      ...props,
      value: policy.plainTextToRichText("replacement"),
      resetKey: "record-2",
    });
    assert.equal(editor.getText(), "replacement");
  } finally {
    await view.dispose();
  }
});

test("readonly/disabled cannot edit via UI; advanced visibly keeps image uploads OPEN", async () => {
  const view = await mount(RichTextEditor, {
    value: policy.plainTextToRichText("zichtbaar"),
    profile: "advanced",
    readOnly: true,
  });
  try {
    assert.equal(view.editor().isEditable, false);
    assert.equal(view.container.querySelector("[role=group]"), null);
    assert.match(view.container.textContent, /Afbeeldingen: OPEN/);
    assert.equal(
      view.container.querySelector("[role=textbox]").getAttribute("aria-readonly"),
      "true",
    );
    await view.render({ profile: "advanced", disabled: true });
    assert.equal(view.editor().isEditable, false);
    assert.ok([...view.container.querySelectorAll("button")].every((button) => button.disabled));
  } finally {
    await view.dispose();
  }
});

test("hyperlink keyboard UI focuses input, rejects unsafe URLs and never submits the parent form", async () => {
  const view = await mount(RichTextEditor, { value: policy.plainTextToRichText("link") }, true);
  try {
    const editor = view.editor();
    let submitted = false;
    view.container.querySelector("form").addEventListener("submit", () => {
      submitted = true;
    });
    await React.act(async () => {
      editor.commands.setTextSelection({ from: 1, to: 5 });
      view.container.querySelector("button[aria-label=Hyperlink]").click();
    });
    let input = view.container.querySelector('input[id$="-href"]');
    assert.equal(document.activeElement, input);
    const setter = Object.getOwnPropertyDescriptor(
      dom.window.HTMLInputElement.prototype,
      "value",
    ).set;
    const change = async (value) => {
      await React.act(async () => {
        setter.call(input, value);
        input.dispatchEvent(new Event("input", { bubbles: true }));
      });
    };
    await change("javascript:alert(1)");
    const unsafeEnter = new KeyboardEvent("keydown", {
      key: "Enter",
      bubbles: true,
      cancelable: true,
    });
    await React.act(async () => input.dispatchEvent(unsafeEnter));
    assert.equal(unsafeEnter.defaultPrevented, true);
    assert.equal(submitted, false);
    assert.equal(input.getAttribute("aria-invalid"), "true");
    await change("https://example.org/");
    const safeEnter = new KeyboardEvent("keydown", {
      key: "Enter",
      bubbles: true,
      cancelable: true,
    });
    await React.act(async () => {
      input.dispatchEvent(safeEnter);
      await new Promise((resolve) => setTimeout(resolve, 20));
    });
    assert.equal(safeEnter.defaultPrevented, true);
    assert.equal(submitted, false);
    assert.equal(view.container.querySelector('input[id$="-href"]'), null);
    assert.match(
      server(policy.canonicalizeEditorDocument(editor.getJSON()), "basic").html,
      /href="https:\/\/example.org\/"/,
    );
    await React.act(async () =>
      view.container.querySelector("button[aria-label=Hyperlink]").click(),
    );
    input = view.container.querySelector('input[id$="-href"]');
    const escape = new KeyboardEvent("keydown", { key: "Escape", bubbles: true, cancelable: true });
    await React.act(async () => {
      input.dispatchEvent(escape);
      await new Promise((resolve) => setTimeout(resolve, 20));
    });
    assert.equal(escape.defaultPrevented, true);
    assert.equal(view.container.querySelector('input[id$="-href"]'), null);
    assert.equal(document.activeElement, editor.view.dom);
  } finally {
    await view.dispose();
  }
});

test("compact toolbar moves only overflow into an accessible menu and preserves selection and undo", async (t) => {
  let width = 720;
  const callbacks = new Set();
  const original = HTMLElement.prototype.getBoundingClientRect;
  t.mock.method(HTMLElement.prototype, "getBoundingClientRect", function () {
    if (this.dataset.slot === "editor-actions") return new dom.window.DOMRect(0, 0, width, 36);
    if (this.parentElement?.dataset.slot === "editor-actions" && this.tagName === "SPAN")
      return new dom.window.DOMRect(0, 0, 36, 36);
    return original.call(this);
  });
  const previous = Object.getOwnPropertyDescriptor(globalThis, "ResizeObserver");
  globalThis.ResizeObserver = class {
    constructor(callback) { this.callback = callback; }
    observe(element) {
      if (element.dataset.slot === "editor-actions") callbacks.add(this.callback);
    }
    unobserve() {}
    disconnect() { callbacks.delete(this.callback); }
  };
  t.after(() => {
    if (previous) Object.defineProperty(globalThis, "ResizeObserver", previous);
    else delete globalThis.ResizeObserver;
  });
  const resize = next => interact(() => {
    width = next;
    for (const callback of callbacks) callback();
  });
  const view = await mount(RichTextEditor, {
    profile: "standard",
    toolbar: "compact",
    value: policy.plainTextToRichText("Kampafspraak"),
  }, true);
  try {
    const editor = view.editor();
    const tools = () => [...view.container.querySelectorAll('[data-slot="editor-actions"] button')]
      .map(button => button.getAttribute("aria-label"));
    const full = tools();
    assert.equal(view.container.querySelector('[role="tablist"]'), null);
    assert.ok(full.includes("Tabel") && full.includes("Scheidingslijn") && full.includes("Hyperlink"));
    assert.ok(!full.includes("Meer opmaakopties"));
    await interact(() => editor.commands.setTextSelection({ from: 1, to: 5 }));
    const selection = editor.state.selection.toJSON();
    await resize(full.length * 36);
    assert.deepEqual(tools(), full);
    await resize(full.length * 36 - 1);
    assert.deepEqual(tools(), [...full.slice(0, -2), "Meer opmaakopties"]);
    await resize(108);
    assert.deepEqual(tools(), ["Vet", "Cursief", "Meer opmaakopties"]);
    const trigger = ribbonCommand(view, "Meer opmaakopties");
    await key(trigger, "ArrowDown");
    const menu = document.querySelector('[role="menu"]');
    assert.ok(menu);
    const items = [...menu.querySelectorAll('[role^="menuitem"]')];
    assert.deepEqual(items.map(item => item.textContent.trim()), full.slice(2));
    assert.equal(items.find(item => item.textContent === "Opnieuw").getAttribute("aria-disabled"), "true");
    await key(menu, "Escape");
    assert.equal(document.querySelector('[role="menu"]'), null);
    assert.deepEqual(editor.state.selection.toJSON(), selection);
    await key(trigger, "Enter");
    await click([...document.querySelectorAll('[role="menuitemcheckbox"]')]
      .find(item => item.textContent === "Onderstrepen"));
    assert.equal(document.querySelector('[role="menu"]'), null);
    assert.equal(editor.isActive("underline"), true);
    assert.deepEqual(editor.state.selection.toJSON(), selection);
    await resize(720);
    assert.deepEqual(tools(), full);
    assert.equal(ribbonCommand(view, "Onderstrepen").getAttribute("aria-pressed"), "true");
    await click(ribbonCommand(view, "Ongedaan"));
    assert.equal(editor.isActive("underline"), false);
    assert.equal(editor.getText(), "Kampafspraak");
    await click(ribbonCommand(view, "Tabel"));
    assert.ok(tools().includes("Rij toevoegen"));
    await click(ribbonCommand(view, "Tabel verwijderen"));
    assert.deepEqual(tools(), full);
  } finally {
    await view.dispose();
  }
  assert.equal(callbacks.size, 0);
});

test("ribbon tab clicks preserve the real document, dirty selection, undo and onChange until a formatting command", async () => {
  const changes = [];
  const view = await mount(
    RichTextEditor,
    {
      profile: "standard",
      value: policy.plainTextToRichText("selectie behouden"),
      onChange: (value) => changes.push(value),
      name: "rich",
    },
    true,
  );
  try {
    const editor = view.editor();
    let submitted = false;
    view.container.querySelector("form").addEventListener("submit", () => {
      submitted = true;
    });
    await interact(() => {
      editor.commands.insertContent("é");
      editor.commands.setTextSelection({ from: 2, to: 7 });
    });
    const documentBefore = editor.getJSON(),
      selectionBefore = editor.state.selection.toJSON();
    const changeCount = changes.length;
    assert.equal(editor.can().undo(), true);
    assert.equal(ribbonCommand(view, "Vet").getAttribute("aria-pressed"), "false");
    for (const label of ["Invoegen", "Start", "Invoegen", "Start"]) {
      const tab = ribbonTab(view, label);
      await click(tab);
      assert.equal(tab.getAttribute("aria-selected"), "true");
      assert.equal(
        view.container.querySelector("[role=tabpanel]").getAttribute("aria-labelledby"),
        tab.id,
      );
      assert.deepEqual(editor.getJSON(), documentBefore);
      assert.deepEqual(editor.state.selection.toJSON(), selectionBefore);
      assert.equal(changes.length, changeCount);
      assert.equal(editor.can().undo(), true);
      assert.equal(submitted, false);
    }
    assert.deepEqual(
      JSON.parse(view.container.querySelector("input[type=hidden][name=rich]").value),
      policy.canonicalizeEditorDocument(documentBefore),
    );
    await click(ribbonCommand(view, "Vet"));
    assert.equal(editor.isActive("bold"), true);
    assert.equal(ribbonCommand(view, "Vet").getAttribute("aria-pressed"), "true");
    assert.deepEqual(editor.state.selection.toJSON(), selectionBefore);
    assert.equal(changes.length, changeCount + 1);
    assert.deepEqual(server(changes.at(-1), "standard").value, changes.at(-1));
    assert.equal(submitted, false);
  } finally {
    await view.dispose();
  }
});

test("ribbon keyboard tabs wrap, Home/End and roving focus never mutate the Tiptap model or selection", async () => {
  const changes = [];
  const view = await mount(RichTextEditor, {
    profile: "standard",
    value: policy.plainTextToRichText("toetsenbordselectie"),
    onChange: (value) => changes.push(value),
  });
  try {
    const editor = view.editor();
    await interact(() => editor.commands.setTextSelection({ from: 2, to: 8 }));
    const before = editor.getJSON(),
      selection = editor.state.selection.toJSON();
    for (const [value, expected] of [
      ["ArrowRight", "Invoegen"],
      ["ArrowRight", "Start"],
      ["ArrowLeft", "Invoegen"],
      ["Home", "Start"],
      ["End", "Invoegen"],
    ]) {
      const current = view.container.querySelector("[role=tab][aria-selected=true]");
      const event = await key(current, value);
      const active = ribbonTab(view, expected);
      assert.equal(event.defaultPrevented, true);
      assert.equal(document.activeElement, active);
      assert.equal(active.getAttribute("aria-selected"), "true");
      assert.equal(active.tabIndex, 0);
      assert.ok(
        [...view.container.querySelectorAll("[role=tab]")]
          .filter((tab) => tab !== active)
          .every((tab) => tab.tabIndex === -1),
      );
      assert.deepEqual(editor.getJSON(), before);
      assert.deepEqual(editor.state.selection.toJSON(), selection);
      assert.equal(changes.length, 0);
    }
  } finally {
    await view.dispose();
  }
});

test("the real ribbon style picker applies H2/H3/paragraph without losing selected text or submitting its form", async () => {
  const changes = [];
  const view = await mount(
    RichTextEditor,
    {
      profile: "standard",
      value: policy.plainTextToRichText("Stijl met selectie"),
      onChange: (value) => changes.push(value),
    },
    true,
  );
  try {
    const editor = view.editor();
    let submitted = false;
    view.container.querySelector("form").addEventListener("submit", () => {
      submitted = true;
    });
    await interact(() => editor.commands.setTextSelection({ from: 2, to: 8 }));
    const selection = editor.state.selection.toJSON(),
      text = editor.getText();
    for (const [label, type, level] of [
      ["Titel", "heading", 2],
      ["Subtitel", "heading", 3],
      ["Normale tekst", "paragraph", undefined],
    ]) {
      const count = changes.length;
      const picker = view.container.querySelector("[role=combobox][aria-label=Tekststijl]");
      assert.ok(picker);
      await key(picker, "ArrowDown");
      assert.ok(document.querySelector("[role=listbox]"), "The real shared Radix Select must open");
      assert.equal(changes.length, count, "Opening the picker cannot change the document");
      assert.deepEqual(editor.state.selection.toJSON(), selection);
      const option = [...document.querySelectorAll("[role=option]")].find(
        (option) => option.textContent.trim() === label,
      );
      assert.ok(option, `The shared style option ${label} must be present`);
      await key(option, "Enter");
      assert.equal(document.querySelector("[role=listbox]"), null);
      assert.equal(editor.state.doc.firstChild.type.name, type);
      if (level) assert.equal(editor.state.doc.firstChild.attrs.level, level);
      assert.equal(editor.getText(), text);
      assert.deepEqual(editor.state.selection.toJSON(), selection);
      assert.equal(changes.length, count + 1);
      assert.equal(document.activeElement, editor.view.dom);
      assert.equal(submitted, false);
      assert.deepEqual(server(changes.at(-1), "standard").value, changes.at(-1));
    }
  } finally {
    await view.dispose();
  }
});

test("active alignment follows the selected paragraph and the icon command edits only that paragraph", async () => {
  const changes = [];
  const initial = {
    schemaVersion: 1,
    content: {
      type: "doc",
      content: [
        {
          type: "paragraph",
          attrs: { textAlign: "center" },
          content: [{ type: "text", text: "Midden" }],
        },
        {
          type: "paragraph",
          attrs: { textAlign: "right" },
          content: [{ type: "text", text: "Rechts" }],
        },
        { type: "paragraph", content: [{ type: "text", text: "Standaard" }] },
      ],
    },
  };
  const view = await mount(RichTextEditor, {
    profile: "standard",
    value: initial,
    onChange: (value) => changes.push(value),
  });
  try {
    const editor = view.editor(),
      positions = [];
    editor.state.doc.descendants((node, position) => {
      if (node.type.name === "paragraph") positions.push(position + 1);
    });
    const assertActive = (expected) => {
      for (const label of ["Links", "Midden", "Rechts", "Uitvullen"])
        assert.equal(
          ribbonCommand(view, label).getAttribute("aria-pressed"),
          String(label === expected),
          `${label} with ${expected} selected`,
        );
    };
    await interact(() => editor.commands.setTextSelection(positions[0]));
    assertActive("Midden");
    await interact(() => editor.commands.setTextSelection(positions[1]));
    assertActive("Rechts");
    await interact(() => editor.commands.setTextSelection(positions[2]));
    assertActive("Links");
    assert.equal(changes.length, 0, "Selection-only alignment updates must never cause a save");
    assert.deepEqual(
      policy.canonicalizeEditorDocument(editor.getJSON()),
      policy.validateRichText(initial),
    );
    await interact(() => editor.commands.setTextSelection(positions[1]));
    await click(ribbonCommand(view, "Uitvullen"));
    assertActive("Uitvullen");
    const value = policy.canonicalizeEditorDocument(editor.getJSON());
    assert.equal(value.content.content[0].attrs.textAlign, "center");
    assert.equal(value.content.content[1].attrs.textAlign, "justify");
    assert.equal(value.content.content[2].attrs, undefined);
    assert.equal(editor.getText(), "Midden\n\nRechts\n\nStandaard");
    assert.equal(changes.length, 1);
    assert.deepEqual(server(value, "standard").value, value);
  } finally {
    await view.dispose();
  }
});

for (const profile of ["standard", "advanced"])
  test(`${profile} contextual ribbon table tools execute real bounded commands and disappear after table deletion`, async () => {
    const changes = [];
    const view = await mount(RichTextEditor, {
      profile,
      value: policy.plainTextToRichText("Behouden tekst"),
      onChange: (value) => changes.push(value),
    });
    try {
      const editor = view.editor();
      const tableDocument = () =>
        policy
          .canonicalizeEditorDocument(editor.getJSON())
          .content.content.find((node) => node.type === "table");
      assert.equal(ribbonTab(view, "Tabel"), undefined);
      assert.equal(view.container.querySelector('button[aria-label="Rij toevoegen"]'), null);
      await click(ribbonTab(view, "Invoegen"));
      await click(ribbonCommand(view, "Tabel"));
      assert.equal(editor.isActive("table"), true);
      assert.equal(tableDocument().content.length, 3);
      assert.equal(tableDocument().content[0].content.length, 3);
      assert.ok(ribbonTab(view, "Tabel"));
      await click(ribbonTab(view, "Tabel"));
      await click(ribbonCommand(view, "Rij toevoegen"));
      await click(ribbonCommand(view, "Kolom toevoegen"));
      assert.equal(tableDocument().content.length, 4);
      assert.ok(tableDocument().content.every((row) => row.content.length === 4));
      assert.deepEqual(server(changes.at(-1), profile).value, changes.at(-1));
      if (profile === "advanced") {
        assert.equal(ribbonCommand(view, "Cellen samenvoegen").disabled, true);
        assert.equal(ribbonCommand(view, "Cel splitsen").disabled, true);
        const cells = [];
        editor.state.doc.descendants((node, position) => {
          if (node.type.name === "tableCell") cells.push(position);
        });
        const count = changes.length;
        await interact(() =>
          editor.commands.setCellSelection({ anchorCell: cells[0], headCell: cells[1] }),
        );
        assert.equal(changes.length, count);
        assert.equal(
          ribbonCommand(view, "Cellen samenvoegen").disabled,
          false,
          "A cell selection must update command availability",
        );
        await click(ribbonCommand(view, "Cellen samenvoegen"));
        assert.ok(
          tableDocument().content.some((row) =>
            row.content.some((cell) => cell.attrs.colspan === 2),
          ),
        );
        assert.equal(ribbonCommand(view, "Cel splitsen").disabled, false);
        assert.deepEqual(server(changes.at(-1), profile).value, changes.at(-1));
        await click(ribbonCommand(view, "Cel splitsen"));
        assert.ok(
          tableDocument().content.every((row) =>
            row.content.every((cell) => cell.attrs.colspan === 1),
          ),
        );
        await click(ribbonCommand(view, "Koprij"));
        assert.ok(tableDocument().content[0].content.every((cell) => cell.type === "tableCell"));
        await click(ribbonCommand(view, "Rij verwijderen"));
        assert.equal(tableDocument().content.length, 3);
        await click(ribbonCommand(view, "Kolom verwijderen"));
        assert.ok(tableDocument().content.every((row) => row.content.length === 3));
      } else {
        for (const label of [
          "Rij verwijderen",
          "Kolom verwijderen",
          "Cellen samenvoegen",
          "Cel splitsen",
          "Koprij",
        ])
          assert.equal(
            [...view.container.querySelectorAll("button[aria-label]")].find(
              (button) => button.getAttribute("aria-label") === label,
            ),
            undefined,
            `${label} remains Advanced-only`,
          );
      }
      await click(ribbonCommand(view, "Tabel verwijderen"));
      assert.equal(tableDocument(), undefined);
      assert.equal(ribbonTab(view, "Tabel"), undefined);
      assert.equal(ribbonTab(view, "Start").getAttribute("aria-selected"), "true");
      assert.equal(view.container.querySelector('button[aria-label="Rij toevoegen"]'), null);
      assert.match(editor.getText(), /Behouden tekst/);
      assert.deepEqual(server(changes.at(-1), profile).value, changes.at(-1));
    } finally {
      await view.dispose();
    }
  });

test("oversized editing blocks native form submission rather than saving a stale valid value", async () => {
  const changes = [];
  const view = await mount(
    RichTextEditor,
    { value: policy.emptyRichText(), onChange: (value) => changes.push(value), name: "content" },
    true,
  );
  try {
    await React.act(async () =>
      view.editor().commands.setContent({
        type: "doc",
        content: [{ type: "paragraph", content: [{ type: "text", text: "a".repeat(50001) }] }],
      }),
    );
    assert.equal(changes.length, 0);
    await view.render({
      value: structuredClone(policy.emptyRichText()),
      onChange: (value) => changes.push(value),
      name: "content",
    });
    assert.equal(view.editor().getText().length, 50001);
    let submitted = false;
    const form = view.container.querySelector("form");
    form.addEventListener("submit", () => {
      submitted = true;
    });
    const event = new SubmitEvent("submit", { bubbles: true, cancelable: true });
    await React.act(async () => form.dispatchEvent(event));
    assert.equal(event.defaultPrevented, true);
    assert.equal(submitted, false);
    assert.equal(view.container.querySelector("input[type=hidden]").disabled, true);
    await view.render({
      value: policy.emptyRichText(),
      name: "content",
      resetKey: "intentional-reset",
    });
    assert.equal(view.editor().getText(), "");
    assert.equal(view.container.querySelector("input[type=hidden]").disabled, false);
  } finally {
    await view.dispose();
  }
});

test("feature subsets reject existing unsupported content instead of silently dropping it", async () => {
  const value = policy.plainTextToRichText("bold");
  value.content.content[0].content[0].marks = [{ type: "bold" }];
  const view = await mount(RichTextEditor, { value, features: ["italic"], name: "content" });
  try {
    assert.equal(view.editor().isEditable, false);
    assert.match(view.container.textContent, /ongeldig rich-textcontract/);
    assert.equal(view.container.querySelector("input[type=hidden]").disabled, true);
  } finally {
    await view.dispose();
  }
});
