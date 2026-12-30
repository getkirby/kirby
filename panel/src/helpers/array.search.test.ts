import { describe, expect, it } from "vitest";
import { search } from "./array";

describe("$helper.array.search()", () => {
	const array = [
		{ text: "apple", code: "AP" },
		{ text: "banana", code: "BA" },
		{ text: "orange", code: "OR" },
		{ text: "grape", code: "GR" }
	];

	it("should return original array if query is empty", () => {
		const result = search(array, "");
		expect(result).toEqual(array);
	});

	it("should return original array without a query", () => {
		expect(search(array, null)).toEqual(array);
		expect(search(array, undefined)).toEqual(array);
	});

	it("should return original array if query is too short", () => {
		const result = search(array, "a", { min: 2 });
		expect(result).toEqual(array);
	});

	it("should filter array with the default text field", () => {
		const result = search(array, "an");
		expect(result).toEqual([
			{ text: "banana", code: "BA" },
			{ text: "orange", code: "OR" }
		]);
	});

	it("should filter array with a custom field", () => {
		const result = search(array, "AP", { field: "code" });
		expect(result).toEqual([{ text: "apple", code: "AP" }]);
	});

	it("should filter array case-insensitively", () => {
		const result = search(array, "Or");
		expect(result).toEqual([{ text: "orange", code: "OR" }]);
	});

	it("should skip items without the searched field", () => {
		const result = search(
			[{ text: "apple" }, { code: "AP" }, { text: "grape" }] as Record<
				string,
				unknown
			>[],
			"a"
		);
		expect(result).toEqual([{ text: "apple" }, { text: "grape" }]);
	});

	it("should respect the limit option", () => {
		const result = search(array, "a", { limit: 1 });
		expect(result).toHaveLength(1);
	});
});
