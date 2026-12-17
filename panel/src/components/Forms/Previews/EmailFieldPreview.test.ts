import { describe, expect, it } from "@test/unit";
import { mount as vueMount } from "@vue/test-utils";
import Link from "@/components/Navigation/Link.vue";
import EmailFieldPreview from "./EmailFieldPreview.vue";

function mount(props = {}, attrs = {}) {
	return vueMount(EmailFieldPreview, {
		props: { value: "mail@getkirby.com", ...props },
		attrs
	});
}

describe("k-email-field-preview", () => {
	// $el
	describe("element", () => {
		it.rendersAs(mount, "P", "k-email-field-preview");
		it.acceptsClass(mount);
		it.acceptsStyle(mount);
		it.inheritsNoAttrs(mount);

		it("keeps the class of the URL preview", () => {
			expect(mount().classes()).toContain("k-url-field-preview");
		});
	});

	// props
	describe("value prop", () => {
		it("links to the email address", () => {
			const wrapper = mount();
			expect(wrapper.findComponent(Link).props()).toMatchObject({
				to: "mail@getkirby.com"
			});
			expect(wrapper.findComponent(Link).text()).toBe("mail@getkirby.com");
		});
	});
});
