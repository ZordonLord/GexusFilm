import fs from "node:fs";
import path from "node:path";
import { fileURLToPath } from "node:url";

const projectRoot = fileURLToPath(new URL(".", import.meta.url));

function readShellCss() {
  const tokens = fs.readFileSync(path.join(projectRoot, "src/styles/tokens.css"), "utf8");
  const shell = fs.readFileSync(path.join(projectRoot, "src/styles/initial-shell.css"), "utf8");
  return `${tokens}\n${shell}`.replace(/<\/style/gi, "<\\/style");
}

export default function initialShellPlugin() {
  return {
    name: "gexusfilm-initial-shell",
    transformIndexHtml: {
      order: "post",
      handler(html) {
        let nextHtml = html;
        const css = readShellCss();

        if (!nextHtml.includes("data-initial-shell")) {
          nextHtml = nextHtml.replace(
            "</head>",
            `  <style data-initial-shell>${css}</style>\n  </head>`,
          );
        }

        nextHtml = nextHtml.replace(
          /<link\b[^>]*\brel=["']stylesheet["'][^>]*>/i,
          (tag) => {
            if (tag.includes("data-main-css") || !/\bhref=["']\/assets\/[^"']+\.css["']/.test(tag)) {
              return tag;
            }

            const hrefMatch = tag.match(/\bhref=["']([^"']+)["']/);
            if (!hrefMatch) return tag;

            const href = hrefMatch[1];
            const crossorigin = /\bcrossorigin(?:\s*=\s*["'][^"']*["'])?/i.test(tag)
              ? " crossorigin"
              : "";

            return [
              `<link rel="preload" as="style" href="${href}"${crossorigin}>`,
              `<link rel="stylesheet" href="${href}" media="print" onload="this.onload=null;this.media='all'" data-main-css${crossorigin}>`,
              `<noscript>${tag}</noscript>`,
            ].join("\n    ");
          },
        );

        return nextHtml;
      },
    },
  };
}
