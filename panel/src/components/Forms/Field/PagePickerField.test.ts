import {
	beforeEach,
	describe,
	expect,
	it,
	vi,
	type MockInstance
} from "@test/unit";
import { mount as vueMount } from "@vue/test-utils";
import Collection from "@/components/Collection/Collection.vue";
import Field from "../Field.vue";
import PagePickerField from "./PagePickerField.vue";

let close: MockInstance;
let open: MockInstance;

function mount(props = {}, attrs = {}) {
	return vueMount(PagePickerField, {
		props: {
			endpoints: { field: "pages/test/fields/related" },
			name: "related",
			value: ["a", "b"],
			...props
		},
		attrs,
		global: {
			stubs: { "k-collection": true }
		}
	});
}

/**
 * The submit listener the field passed to the picker dialog
 */
function submit() {
	return open.mock.calls.at(-1)?.[1].on.submit;
}

describe("k-pagepicker-field", () => {
	beforeEach(() => {
		vi.spyOn(window.panel.api, "get").mockResolvedValue([]);
		close = vi.spyOn(window.panel.dialog, "close");
		open = vi
			.spyOn(window.panel.dialog, "open")
			.mockResolvedValue(window.panel.dialog.state());
	});

	// $el
	describe("element", () => {
		it.rendersAs(mount, Field, "k-pagepicker-field");
		it.acceptsClass(mount);
		it.acceptsStyle(mount);
		it.inheritsNoAttrs(mount);
	});

	// computed
	describe("emptyProps computed", () => {
		function empty(props = {}) {
			const wrapper = mount(props);
			return wrapper.findComponent(Collection).props("empty");
		}

		it("asks for a single page by default", () => {
			expect(empty()).toStrictEqual({
				icon: "page",
				text: "field.pages.empty.single"
			});
		});

		it("asks for pages when multiple can be selected", () => {
			expect(empty({ multiple: true }).text).toBe("field.pages.empty");
		});

		it("asks for a single page when the max is 1", () => {
			expect(empty({ max: 1, multiple: true }).text).toBe(
				"field.pages.empty.single"
			);
		});

		it("prefers the empty prop", () => {
			expect(empty({ empty: "No pages yet", multiple: true }).text).toBe(
				"No pages yet"
			);
		});
	});

	// lifecycle
	describe("mounted hook", () => {
		it("listens to deleted pages until unmounted", () => {
			const on = vi.spyOn(window.panel.events, "on");
			const off = vi.spyOn(window.panel.events, "off");
			const wrapper = mount();
			const handler = wrapper.vm.onDelete;
			expect(on).toHaveBeenCalledWith("page.delete", handler);
			wrapper.unmount();
			expect(off).toHaveBeenCalledWith("page.delete", handler);
		});
	});

	// methods
	describe("onDelete()", () => {
		it("removes the deleted page", () => {
			const wrapper = mount({ value: ["page://a", "page://b"] });
			wrapper.vm.onDelete({
				event: "page.delete",
				page: { id: "a", uuid: "page://a" }
			});
			expect(wrapper.emitted("input")).toStrictEqual([[["page://b"]]]);
		});
	});

	describe("open()", () => {
		it("opens the picker dialog with the value", () => {
			const wrapper = mount();
			wrapper.vm.open();

			expect(open).toHaveBeenCalledWith("pages/test/fields/related/picker", {
				query: { value: ["a", "b"] },
				on: { drop: undefined, submit: expect.any(Function) }
			});
		});

		it("applies the IDs submitted by the picker dialog", () => {
			const wrapper = mount();
			wrapper.vm.open();

			submit()({ ids: ["a"], items: [{ id: "a" }] });

			expect(wrapper.emitted("input")).toStrictEqual([[["a"]]]);
			expect(close).toHaveBeenCalledOnce();
		});

		it("ignores a submission without IDs", () => {
			const wrapper = mount();
			wrapper.vm.open();

			// the save shortcut can submit the dialog's value prop,
			// which is a plain array of IDs instead of the selection
			submit()(["a", "b"]);

			expect(wrapper.emitted("input")).toBeUndefined();
			expect(close).not.toHaveBeenCalled();
		});
	});
});
