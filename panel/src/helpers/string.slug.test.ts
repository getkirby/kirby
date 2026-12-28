import { describe, expect, it } from "vitest";
import { slug } from "./string";

describe("$helper.string.slug()", () => {
	it("should replace spaces", () => {
		const result = slug("a b c");
		expect(result).toBe("a-b-c");
	});

	it("should replace slashes with dashes", () => {
		const result = slug("a/b/c");
		expect(result).toBe("a-b-c");
	});

	it("should replace slashes with custom separator", () => {
		const result = slug("a/b/c", [], "", "%");
		expect(result).toBe("a%b%c");
	});

	it("should replace non-allowed characters", () => {
		const result = slug("æöß");
		expect(result).toBe("");
	});

	it("should replace non-word characters", () => {
		const result = slug("@a.b*c!");
		expect(result).toBe("a-b-c");
	});

	it("should trim correctly", () => {
		const result = slug(" abc ");
		expect(result).toBe("abc");
	});

	it("should remove non-asci characters", () => {
		const result = slug("❤️");
		expect(result).toBe("");
	});

	it("should remove non-ascii characters between others", () => {
		const result = slug("ab日本cd");
		expect(result).toBe("abcd");
	});

	it("should remove double seperators", () => {
		const result = slug("a--b  c");
		expect(result).toBe("a-b-c");
	});

	it("should apply rules", () => {
		const rules: Record<string, string>[] = [
			{ å: "a" },
			{ á: "a" },
			{ ö: "oe" },
			{ ß: "ss" },
			{ İ: "i" }
		];

		const result = slug("åöß", rules);
		expect(result).toBe("aoess");
	});

	it("should handle plus signs", () => {
		const rules = [{ "+": "-plus-" }];

		const result = slug("1+1", rules);
		expect(result).toBe("1-plus-1");
	});

	it("should apply rules with alternative characters", () => {
		const rules = [{ "ò|ó|ö|ø": "o", "ß|ẞ": "ss" }];

		const result = slug("Wörld Gruß", rules);
		expect(result).toBe("world-gruss");
	});

	it("should apply slash-delimited rules", () => {
		const result = slug("foo", [{ "/o/": "0" }]);
		expect(result).toBe("f00");
	});

	it("should apply slash-delimited rules with alternative characters", () => {
		const result = slug("Wörld", [{ "/ò|ó|ö|ø/": "o" }]);
		expect(result).toBe("world");
	});

	it("handles asterisks", () => {
		const resultA = slug("***");
		expect(resultA).toBe("");

		const resultB = slug("***a***b***");
		expect(resultB).toBe("a-b");
	});

	it("should produces safe filenames", () => {
		const result = slug("-what a view@2x.png_", [], "a-z0-9@._-");
		expect(result).toBe("what-a-view@2x.png");
	});

	it("should keep allowed characters", () => {
		const result = slug("foo_bar", [], "a-z0-9_");
		expect(result).toBe("foo_bar");
	});

	it("should trim allowed non-alphanumeric characters at the edges", () => {
		const result = slug("_foo_bar_", [], "a-z0-9_");
		expect(result).toBe("foo_bar");
	});

	it("should not trim when disabled", () => {
		const result = slug("-foo bar-", [], "", "-", false);
		expect(result).toBe("-foo-bar-");
	});

	it("should keep allowed characters at the edges when not trimming", () => {
		const result = slug("foo_", [], "a-z0-9_", "-", false);
		expect(result).toBe("foo_");
	});

	it("should still collapse separators when not trimming", () => {
		const result = slug("foo  ", [], "", "-", false);
		expect(result).toBe("foo-");
	});

	it("should return empty string when undefined param sent", () => {
		const result = slug(undefined);
		expect(result).toBe("");
	});

	it("should return empty string when null param sent", () => {
		const result = slug(null);
		expect(result).toBe("");
	});
});
