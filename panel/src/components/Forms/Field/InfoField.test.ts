import { describe, expect, it } from "@test/unit";
import { mount as vueMount } from "@vue/test-utils";
import InfoField from "./InfoField.vue";

const Field = {
	name: "k-field",
	template: `<div><slot name="header" /><slot /></div>`
};

function mount(props = {}, attrs = {}) {
	return vueMount(InfoField, { props, attrs });
}

// a literal <k-field> tag only renders the default slot
function field(props = {}) {
	return vueMount(InfoField, {
		props,
		global: {
			stubs: { "k-field": Field }
		}
	});
}

describe("k-info-field", () => {
	// $el
	describe("element", () => {
		it.rendersAs(mount, "K-FIELD", "k-info-field");
		it.acceptsClass(mount);
		it.acceptsStyle(mount);
		it.inheritsNoAttrs(mount);
	});

	// props
	describe("help prop", () => {
		it("passes the help text to the k-field", () => {
			const wrapper = mount({ help: "Some help" });
			expect(wrapper.attributes("help")).toBe("Some help");
		});
	});

	describe("icon prop", () => {
		it("passes the icon to the k-box", () => {
			const wrapper = mount({ icon: "alert" });
			expect(wrapper.find("k-box").attributes("icon")).toBe("alert");
		});
	});

	describe("label prop", () => {
		it("renders the label as headline", () => {
			const wrapper = field({ label: "Note" });
			expect(wrapper.find("k-headline").text()).toBe("Note");
		});

		it("renders no headline without label", () => {
			const wrapper = field();
			expect(wrapper.find("k-headline").exists()).toBe(false);
		});
	});

	describe("name prop", () => {
		it("passes the name to the k-field", () => {
			const wrapper = mount({ name: "quickGuide" });
			expect(wrapper.attributes("name")).toBe("quickGuide");
		});
	});

	describe("text prop", () => {
		it("passes the text to the k-text in the k-box", () => {
			const wrapper = mount({ text: "Some info" });
			expect(wrapper.find("k-box k-text").attributes("text")).toBe("Some info");
		});
	});

	describe("theme prop", () => {
		it("defaults to info", () => {
			const wrapper = mount();
			expect(wrapper.find("k-box").attributes("theme")).toBe("info");
		});

		it("passes the theme to the k-box", () => {
			const wrapper = mount({ theme: "negative" });
			expect(wrapper.find("k-box").attributes("theme")).toBe("negative");
		});
	});

	describe("type prop", () => {
		it("passes the type to the k-field", () => {
			const wrapper = mount({ type: "info" });
			expect(wrapper.attributes("type")).toBe("info");
		});
	});
});
