import { describe, expect, it } from "@test/unit";
import { mount as vueMount } from "@vue/test-utils";
import Box from "@/components/Layout/Box.vue";
import Column from "@/components/Layout/Column.vue";
import FieldsetComponent from "./Fieldset.vue";
import ModelForm from "./ModelForm.vue";

type Field = Record<string, unknown>;
type Fields = Record<string, Field>;
type ResolvedField = Field & {
	endpoints: Record<string, string>;
	hasDiff: boolean;
};
type ResolvedFields = Record<string, ResolvedField>;
type ResolvedColumn = {
	fields: ResolvedFields;
	sticky?: boolean;
	width?: string;
};

const columns = {
	0: { width: "1/2", fields: { headline: { type: "text" } } },
	1: { width: "1/2", sticky: true, fields: { text: { type: "textarea" } } }
};

// like the real one, it emits `submit` as a component event
const Fieldset = {
	props: ["disabled", "fields", "value"],
	emits: ["input", "submit"],
	template: '<div class="k-fieldset" />'
};

function mount(props = {}, attrs = {}, stubs = {}) {
	return vueMount(ModelForm, {
		props: { api: "pages/test", columns, ...props },
		attrs,
		global: { stubs }
	});
}

describe("k-model-form", () => {
	// $el
	describe("element", () => {
		it.rendersAs(mount, "FORM", "k-model-form");
		it.acceptsClass(mount);
		it.acceptsStyle(mount);
	});

	// props
	describe("columns prop", () => {
		it("renders a column for each column of the tab", () => {
			const wrapper = mount({ content: { headline: "Test" } });
			const rendered = wrapper
				.findAllComponents(Column)
				.filter((column) => column.findComponent(FieldsetComponent).exists());

			expect(rendered.length).toBe(2);
			expect(rendered[0].props()).toMatchObject({ width: "1/2" });
			expect(rendered[1].props()).toMatchObject({ sticky: true });
			expect(wrapper.findAllComponents(FieldsetComponent).length).toBe(2);
		});
	});

	describe("empty prop", () => {
		it("renders the empty state instead of the form", () => {
			const wrapper = mount({ columns: {}, empty: "No blueprint" });

			expect(wrapper.findComponent(Box).exists()).toBe(true);
			expect(wrapper.find("form").exists()).toBe(false);
		});
	});

	describe("lock prop", () => {
		it("disables the fieldsets of a locked model", () => {
			const wrapper = mount({
				lock: { isLegacy: false, isLocked: true, modified: null, user: {} }
			});

			expect(wrapper.attributes("data-locked")).toBe("true");

			const fieldsets = wrapper.findAllComponents(FieldsetComponent);
			expect(fieldsets).toHaveLength(2);

			for (const fieldset of fieldsets) {
				expect(fieldset.props()).toMatchObject({ disabled: true });
			}
		});

		it("keeps the fieldsets of an unlocked model editable", () => {
			const wrapper = mount({
				lock: { isLegacy: false, isLocked: false, modified: null, user: {} }
			});

			expect(wrapper.attributes("data-locked")).toBe("false");

			const fieldsets = wrapper.findAllComponents(FieldsetComponent);
			expect(fieldsets).toHaveLength(2);

			for (const fieldset of fieldsets) {
				expect(fieldset.props()).toMatchObject({ disabled: false });
			}
		});
	});

	// computed
	describe("isEmpty computed", () => {
		it("is true when there are no columns but a text to show", () => {
			const wrapper = mount({ columns: {}, empty: "No blueprint" });
			expect(wrapper.vm.isEmpty).toBe(true);
		});

		it.each([undefined, ""])("is false when the text is %o", (empty) => {
			const wrapper = mount({ columns: {}, empty });
			expect(wrapper.vm.isEmpty).toBe(false);
		});

		it("is false when there are columns", () => {
			const wrapper = mount({ empty: "No blueprint" });
			expect(wrapper.vm.isEmpty).toBe(false);
		});
	});

	describe("isLocked computed", () => {
		it.each([
			[{ lock: { isLocked: true } }, true],
			[{ lock: { isLocked: false } }, false],
			[{ lock: false }, false],
			[{}, false]
		])("reads the lock state from %o", (props, expected) => {
			const wrapper = mount(props);
			expect(wrapper.vm.isLocked).toBe(expected);
		});
	});

	describe("resolvedColumns computed", () => {
		it("keeps the column props and resolves its fields", () => {
			const wrapper = mount({
				columns: {
					0: { width: "2/3", fields: { headline: { type: "text" } } }
				}
			});

			const resolved = wrapper.vm.resolvedColumns as Record<
				string,
				ResolvedColumn
			>;

			expect(resolved[0].width).toBe("2/3");
			expect(resolved[0].fields.headline.endpoints.field).toBe(
				"pages/test/fields/headline"
			);
		});
	});

	// methods
	describe("fieldsWithAdditionalData()", () => {
		function resolve(props = {}, fields: Fields = {}): ResolvedFields {
			const wrapper = mount(props);
			return wrapper.vm.fieldsWithAdditionalData(fields) as ResolvedFields;
		}

		it("points regular fields at the field endpoint", () => {
			const fields = resolve({}, { headline: { type: "text" } });

			expect(fields.headline.endpoints).toStrictEqual({
				model: "pages/test",
				field: "pages/test/fields/headline"
			});
		});

		it("flags fields with unsaved changes", () => {
			const fields = resolve(
				{ diff: { headline: "changed" } },
				{ headline: { type: "text" }, text: { type: "textarea" } }
			);

			expect(fields.headline.hasDiff).toBe(true);
			expect(fields.text.hasDiff).toBe(false);
		});

		it("survives a missing diff", () => {
			const fields = resolve(
				{ diff: undefined },
				{ headline: { type: "text" } }
			);
			expect(fields.headline.hasDiff).toBe(false);
		});
	});

	// events
	describe("input event", () => {
		it("passes on the input of a fieldset", () => {
			const wrapper = mount({}, {}, { "k-fieldset": Fieldset });
			wrapper.findComponent(Fieldset).vm.$emit("input", { title: "A" });
			expect(wrapper.emitted("input")).toStrictEqual([[{ title: "A" }]]);
		});
	});

	describe("submit event", () => {
		it("submits the form and the fieldsets", () => {
			const wrapper = mount({}, {}, { "k-fieldset": Fieldset });
			const event = new Event("submit", { cancelable: true });

			wrapper.find("form").element.dispatchEvent(event);
			expect(wrapper.emitted("submit")).toStrictEqual([[event]]);

			// the browser must not send the form itself
			expect(event.defaultPrevented).toBe(true);

			wrapper.findComponent(Fieldset).vm.$emit("submit", "fieldset");
			expect(wrapper.emitted("submit")).toStrictEqual([[event], ["fieldset"]]);
		});
	});
});
