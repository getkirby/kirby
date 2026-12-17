import { describe, expect, it } from "@test/unit";
import { mount as vueMount } from "@vue/test-utils";
import Writer from "@/components/Forms/Input/WriterInput.vue";
import BlockFigureCaption from "./BlockFigureCaption.vue";

function mount(props = {}, attrs = {}) {
	return vueMount(BlockFigureCaption, {
		props: { value: "Hello", ...props },
		attrs
	});
}

function writer(wrapper: ReturnType<typeof mount>) {
	return wrapper.findComponent(Writer);
}

describe("k-block-figure-caption", () => {
	// $el
	describe("element", () => {
		it.rendersAs(mount, "FIGCAPTION", "k-block-figure-caption");
		it.acceptsClass(mount);
		it.acceptsStyle(mount);

		it("renders an inline writer without marks and spellcheck", () => {
			expect(writer(mount()).props()).toMatchObject({
				disabled: false,
				inline: true,
				marks: false,
				spellcheck: false,
				value: "Hello"
			});
		});
	});

	// props
	describe("disabled prop", () => {
		it("disables the writer", () => {
			expect(writer(mount({ disabled: true })).props()).toMatchObject({
				disabled: true
			});
		});
	});

	describe("marks prop", () => {
		it("passes the marks", () => {
			const wrapper = mount({ marks: ["bold", "italic"] });
			expect(writer(wrapper).props()).toMatchObject({
				marks: ["bold", "italic"]
			});
		});
	});

	// events
	describe("input event", () => {
		it("emits the changed caption", () => {
			const wrapper = mount();
			writer(wrapper).vm.$emit("input", "Hi");
			expect(wrapper.emitted("input")).toStrictEqual([["Hi"]]);
		});
	});
});
