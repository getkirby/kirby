import { describe, expect, it } from "@test/unit";
import { mount as vueMount } from "@vue/test-utils";
import Tag from "@/components/Navigation/Tag.vue";
import ArrayFieldPreview from "./ArrayFieldPreview.vue";

function mount(props = {}, attrs = {}) {
	return vueMount(ArrayFieldPreview, {
		props: { value: [{ a: 1 }, { a: 2 }], ...props },
		attrs
	});
}

function texts(wrapper: ReturnType<typeof mount>) {
	return wrapper
		.findAllComponents(Tag)
		.map((tag) => (tag.props() as { text?: string }).text);
}

describe("k-array-field-preview", () => {
	// $el
	describe("element", () => {
		it.rendersAs(mount, "UL", "k-array-field-preview");
		it.acceptsClass(mount);
		it.acceptsStyle(mount);
		it.inheritsNoAttrs(mount);

		it("keeps the class of the tags preview", () => {
			expect(mount().classes()).toContain("k-tags-field-preview");
		});
	});

	// computed
	describe("tags computed", () => {
		it("counts the entries", () => {
			expect(texts(mount())).toStrictEqual(["2 entries"]);
		});

		it("counts a single entry", () => {
			expect(texts(mount({ value: [{ a: 1 }] }))).toStrictEqual(["1 entry"]);
		});
	});
});
