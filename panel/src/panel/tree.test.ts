import { describe, expect, it } from "vitest";
import { replace } from "./tree";

function tree() {
	return {
		component: "k-panel-inside",
		props: { class: "k-a" },
		slots: {
			default: [
				{ component: "k-header", props: {}, slots: { default: ["A"] } },
				{ tag: "div", children: [{ tag: "p", children: ["B"] }] }
			]
		}
	};
}

describe("tree", () => {
	describe("replace()", () => {
		it("replaces a node in a slot", () => {
			const before = tree();
			const after = replace(before, "root.default.0.default.0", "C");

			expect(after).toStrictEqual({
				...before,
				slots: {
					default: [
						{ component: "k-header", props: {}, slots: { default: ["C"] } },
						before.slots.default[1]
					]
				}
			});
		});

		it("replaces a node in element children", () => {
			const after = replace(tree(), "root.default.1.default.0", {
				tag: "em"
			}) as ReturnType<typeof tree>;

			expect(after.slots.default[1]).toStrictEqual({
				tag: "div",
				children: [{ tag: "em" }]
			});
		});

		it("keeps untouched nodes and doesn't change the tree", () => {
			const before = tree();
			const after = replace(
				before,
				"root.default.1.default.0",
				"C"
			) as ReturnType<typeof tree>;

			expect(after).not.toBe(before);
			expect(after.slots.default[0]).toBe(before.slots.default[0]);
			expect(before.slots.default[1].children![0]).toStrictEqual({
				tag: "p",
				children: ["B"]
			});
		});

		it("replaces the root", () => {
			expect(replace(tree(), "root", "C")).toBe("C");
		});

		it("throws for paths that don't exist", () => {
			expect(() => replace(tree(), "root.default.5", "C")).toThrow(
				"Invalid tree path: default.5"
			);

			expect(() =>
				replace(tree(), "root.default.0.default.0.default.0", "C")
			).toThrow("Invalid tree path: default.0");
		});
	});
});
