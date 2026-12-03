import { describe, expect, it } from "vitest";
import shared from "./shared.css?raw";

/** Top-level selectors or at-rule preludes of a stylesheet, comments removed. */
function topLevelPreludes(css: string): string[] {
  const preludes: string[] = [];
  let depth = 0;
  let prelude = "";
  for (const ch of css.replace(/\/\*[\s\S]*?\*\//g, "")) {
    if (ch === "{") {
      if (depth === 0) preludes.push(prelude.trim());
      depth++;
    } else if (ch === "}") {
      depth--;
      if (depth === 0) prelude = "";
    } else if (depth === 0) {
      prelude += ch;
    }
  }
  return preludes;
}

const sheets = Object.entries(
  import.meta.glob<string>("../features/*/*.css", {
    query: "?raw",
    import: "default",
    eager: true,
  }),
).map(([path, css]) => ({ path, css, feature: path.split("/")[2] ?? "" }));

describe("feature stylesheets are global, so each stays under its own scope", () => {
  it.each(sheets)("$feature: $path", ({ feature, css }) => {
    const bad = topLevelPreludes(css).filter(
      (p) => p !== `:where(.f-${feature})` && !p.startsWith("@page"),
    );
    expect(bad).toEqual([]);
  });

  it("shared.css defines each top-level selector once", () => {
    const preludes = topLevelPreludes(shared);
    const duplicates = preludes.filter((p, i) => preludes.indexOf(p) !== i);
    expect(duplicates).toEqual([]);
  });
});
