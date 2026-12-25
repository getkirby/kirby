import { describe, expect, it } from "vitest";
import url from "./url";

describe("$helper.url.buildQuery", () => {
	it("should build query", () => {
		const query = url.buildQuery({
			search: "Test"
		});

		expect(query.toString()).toStrictEqual("search=Test");
	});

	it("should skip null", () => {
		const query = url.buildQuery({
			search: "Test",
			page: null
		});

		expect(query.toString()).toStrictEqual("search=Test");
	});

	it("should remove null from origin", () => {
		const query = url.buildQuery(
			{
				search: null
			},
			"?page=1&search=Test"
		);

		expect(query.toString()).toStrictEqual("page=1");
	});

	it("should nest objects", () => {
		const query = url.buildQuery({
			fields: {
				gallery: { page: 2, searchterm: "Test" }
			}
		});

		expect(decodeURIComponent(query.toString())).toStrictEqual(
			"fields[gallery][page]=2&fields[gallery][searchterm]=Test"
		);
	});

	it("should only replace the addressed scope", () => {
		const query = url.buildQuery(
			{
				fields: { gallery: { page: 2 } }
			},
			"?fields%5Bcover%5D%5Bpage%5D=3&fields%5Bgallery%5D%5Bpage%5D=1"
		);

		expect(decodeURIComponent(query.toString())).toStrictEqual(
			"fields[cover][page]=3&fields[gallery][page]=2"
		);
	});

	it("should remove a nested null", () => {
		const query = url.buildQuery(
			{
				fields: { gallery: { searchterm: null } }
			},
			"?fields%5Bgallery%5D%5Bpage%5D=1&fields%5Bgallery%5D%5Bsearchterm%5D=Test"
		);

		expect(decodeURIComponent(query.toString())).toStrictEqual(
			"fields[gallery][page]=1"
		);
	});

	it("should nest lists", () => {
		const query = url.buildQuery({
			items: ["a,b.jpg", "c.jpg"]
		});

		expect([...query.entries()]).toStrictEqual([
			["items[0]", "a,b.jpg"],
			["items[1]", "c.jpg"]
		]);
	});

	it("should replace a list from origin as a whole", () => {
		const query = url.buildQuery(
			{
				value: ["c.jpg"]
			},
			"?page=1&value%5B0%5D=a.jpg&value%5B1%5D=b.jpg"
		);

		expect([...query.entries()]).toStrictEqual([
			["page", "1"],
			["value[0]", "c.jpg"]
		]);
	});

	it("should replace a list from origin with an empty list", () => {
		const query = url.buildQuery(
			{
				value: []
			},
			"?page=1&value%5B0%5D=a.jpg&value%5B1%5D=b.jpg"
		);

		expect(query.toString()).toStrictEqual("page=1&value=");
	});

	it("should remove a list from origin with null", () => {
		const query = url.buildQuery(
			{
				value: null
			},
			"?page=1&value%5B0%5D=a.jpg&value%5B1%5D=b.jpg"
		);

		expect(query.toString()).toStrictEqual("page=1");
	});

	it("should skip undefined", () => {
		const query = url.buildQuery({
			search: "Test",
			page: undefined
		});

		expect(query.toString()).toStrictEqual("search=Test");
	});

	it("should keep values from origin", () => {
		const origin = "?page=1";

		const query = url.buildQuery(
			{
				search: "Test"
			},
			origin
		);

		expect(query.toString()).toStrictEqual("page=1&search=Test");
	});

	it("should keep values from URL origin", () => {
		const origin = new URL("https://getkirby.com/?page=1");

		const query = url.buildQuery(
			{
				search: "Test"
			},
			origin
		);

		expect(query.toString()).toStrictEqual("page=1&search=Test");
	});
});
