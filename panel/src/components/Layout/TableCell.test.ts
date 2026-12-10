import { describe, expect, it, vi } from "@test/unit";
import { mount as vueMount } from "@vue/test-utils";
import ArrayFieldPreview from "@/components/Forms/Previews/ArrayFieldPreview.vue";
import DateFieldPreview from "@/components/Forms/Previews/DateFieldPreview.vue";
import ObjectFieldPreview from "@/components/Forms/Previews/ObjectFieldPreview.vue";
import TextFieldPreview from "@/components/Forms/Previews/TextFieldPreview.vue";
import ToggleFieldPreview from "@/components/Forms/Previews/ToggleFieldPreview.vue";
import TableCell from "./TableCell.vue";

/**
 * A table cell type as plugins register it
 */
function plugin() {
	return {
		props: ["column", "disabled", "field", "row", "value"],
		emits: ["input"],
		render: () => null
	};
}

const plugins = {
	"k-table-date-cell": plugin(),
	"k-table-status-cell": plugin()
};

const components = {
	"k-array-field-preview": ArrayFieldPreview,
	"k-date-field-preview": DateFieldPreview,
	"k-object-field-preview": ObjectFieldPreview,
	"k-text-field-preview": TextFieldPreview,
	"k-toggle-field-preview": ToggleFieldPreview,
	...plugins
};

function mount(props = {}, attrs = {}) {
	return vueMount(TableCell, {
		props: { column: {}, value: "Hello", ...props },
		attrs,
		global: { components: plugins }
	});
}

// the preview the cell renders
function cell(wrapper: ReturnType<typeof mount>) {
	const previews = Object.values(components).map((preview) =>
		wrapper.findComponent(preview)
	);

	return previews.find((preview) => preview.exists()) ?? previews[0];
}

function component(wrapper: ReturnType<typeof mount>) {
	return Object.entries(components).find(([, preview]) =>
		wrapper.findComponent(preview).exists()
	)?.[0];
}

describe("k-table-cell", () => {
	// $el
	describe("element", () => {
		it.rendersAs(mount, "TD", "k-table-cell");
		it.acceptsClass(mount);
		it.acceptsStyle(mount);
		it.inheritsNoAttrs(mount);

		it("renders the value as text by default", () => {
			const wrapper = mount();
			expect(component(wrapper)).toBe("k-text-field-preview");
			expect(cell(wrapper).props()).toMatchObject({
				column: {},
				value: "Hello"
			});
		});
	});

	// props
	describe("column prop", () => {
		it("aligns the cell", () => {
			const wrapper = mount({ column: { align: "right" } });
			expect(wrapper.attributes("data-align")).toBe("right");
		});

		it("previews the value by the column type", () => {
			const wrapper = mount({ column: { type: "date" }, value: "2024-03-05" });
			expect(component(wrapper)).toBe("k-date-field-preview");
		});

		it("prefers a field preview over a table cell type", () => {
			const wrapper = mount({ column: { type: "date" } });
			expect(component(wrapper)).toBe("k-date-field-preview");
		});

		it("uses a table cell type without field preview", () => {
			const wrapper = mount({ column: { type: "status" } });
			expect(component(wrapper)).toBe("k-table-status-cell");
		});
	});

	describe("disabled prop", () => {
		it("disables the preview", () => {
			const wrapper = mount({
				column: { type: "toggle" },
				disabled: true,
				value: true
			});
			expect(wrapper.findComponent(ToggleFieldPreview).props()).toMatchObject({
				disabled: true
			});
		});
	});

	describe("field prop", () => {
		it("previews the value by the field type", () => {
			const field = { type: "date" };
			const wrapper = mount({ field });
			expect(component(wrapper)).toBe("k-date-field-preview");
			expect(cell(wrapper).props("field")).toStrictEqual(field);
		});

		it("gives way to the column type", () => {
			const wrapper = mount({
				column: { type: "status" },
				field: { type: "date" }
			});
			expect(component(wrapper)).toBe("k-table-status-cell");
		});
	});

	describe("id prop", () => {
		it("marks the column", () => {
			const wrapper = mount({ id: "title" });
			expect(wrapper.attributes("data-column-id")).toBe("title");
		});
	});

	describe("mobile prop", () => {
		it("hides the cell on mobile by default", () => {
			expect(mount().attributes("data-mobile")).toBe("false");
		});

		it("keeps the cell on mobile", () => {
			expect(mount({ mobile: true }).attributes("data-mobile")).toBe("true");
		});
	});

	describe("row prop", () => {
		it("passes the row to the preview", () => {
			const row = { id: "a", title: "Hello" };
			const wrapper = mount({ column: { type: "status" }, row });
			expect(cell(wrapper).props()).toMatchObject({ row });
		});
	});

	describe("value prop", () => {
		it("previews an array without type", () => {
			const wrapper = mount({ value: ["a", "b"] });
			expect(component(wrapper)).toBe("k-array-field-preview");
		});

		it("previews an object without type", () => {
			const wrapper = mount({ value: { a: 1 } });
			expect(component(wrapper)).toBe("k-object-field-preview");
		});

		it.each([[""], [null], [[]], [{}]])(
			"renders nothing for the empty value %j",
			(value) => {
				const wrapper = mount({ value });
				expect(wrapper.element.children).toHaveLength(0);
			}
		);

		it("renders zero", () => {
			const wrapper = mount({ value: 0 });
			expect(cell(wrapper).props("value")).toBe(0);
		});
	});

	// events
	describe("click event", () => {
		it("passes clicks on to the listener", async () => {
			const onClick = vi.fn();
			const wrapper = mount({}, { onClick });
			await wrapper.trigger("click");
			expect(onClick).toHaveBeenCalledOnce();
		});
	});

	describe("input event", () => {
		it("emits the edited value", () => {
			const wrapper = mount({ column: { type: "toggle" }, value: true });
			wrapper.findComponent(ToggleFieldPreview).vm.$emit("input", false);
			expect(wrapper.emitted("input")).toStrictEqual([[false]]);
		});
	});
});
