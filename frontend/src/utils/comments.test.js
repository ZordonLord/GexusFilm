import assert from "node:assert/strict";
import test from "node:test";

import {
  commentErrorMessage,
  formatCommentDate,
  truncateComment,
} from "./comments.js";

test("truncateComment keeps short text and shortens long text", () => {
  assert.equal(truncateComment("  Короткий текст  "), "Короткий текст");
  const long = "а".repeat(200);
  const result = truncateComment(long, 180);
  assert.equal(result.length, 180);
  assert.ok(result.endsWith("…"));
});

test("formatCommentDate rejects invalid dates", () => {
  assert.equal(formatCommentDate("not-a-date"), "");
  assert.notEqual(formatCommentDate("2026-12-08T10:00:00Z"), "");
});

test("commentErrorMessage maps moderation issues and API codes", () => {
  assert.match(commentErrorMessage({
    response: { data: { error: { details: [{ field: "body", issue: "links" }] } } },
  }), /Ссылки/);
  assert.match(commentErrorMessage({
    response: { data: { error: { details: [{ field: "body", issue: "profanity" }] } } },
  }), /нецензурную/);
  assert.match(commentErrorMessage({
    response: { data: { error: { code: "CONFLICT" } } },
  }), /уже отправлен/);
  assert.match(commentErrorMessage({
    response: { data: { error: { code: "RATE_LIMITED" } }, headers: { "retry-after": "30" } },
  }), /через 30 с/);
});
