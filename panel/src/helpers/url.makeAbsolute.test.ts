import { describe, expect, it, vi } from "vitest";
import url from "./url";

describe("$helper.url.makeAbsolute", () => {
	it("should not touch absolute URLs", () => {
		const result = url.makeAbsolute("https://getkirby.com");
		expect(result).toStrictEqual("https://getkirby.com");
	});

	it("should make URLs absolute", () => {
		vi.stubGlobal("location", new URL("https://getkirby.com"));

		const result = url.makeAbsolute("/foo");
		expect(result).toStrictEqual("https://getkirby.com/foo");
	});

	it("should resolve paths below the origin's path", () => {
		const origin = "https://getkirby.com/panel/";

		expect(url.makeAbsolute("/pages/a", origin)).toStrictEqual(
			"https://getkirby.com/panel/pages/a"
		);
		expect(url.makeAbsolute("pages/a", origin)).toStrictEqual(
			"https://getkirby.com/panel/pages/a"
		);
		expect(url.makeAbsolute("/panelists", origin)).toStrictEqual(
			"https://getkirby.com/panel/panelists"
		);
	});

	it("should not repeat the origin's path", () => {
		const origin = "https://getkirby.com/panel/";

		expect(url.makeAbsolute("/panel", origin)).toStrictEqual(
			"https://getkirby.com/panel"
		);
		expect(url.makeAbsolute("/panel/", origin)).toStrictEqual(
			"https://getkirby.com/panel/"
		);
		expect(url.makeAbsolute("/panel/site", origin)).toStrictEqual(
			"https://getkirby.com/panel/site"
		);
	});
});
