import { describe, it, expect } from "@test/unit";
import { mount as vueMount } from "@vue/test-utils";
import Definition from "@/components/Layout/Definition.vue";
import Definitions from "@/components/Layout/Definitions.vue";
import Checklist from "@/components/Text/Checklist.vue";
import ValidationIssues from "./ValidationIssues.vue";

function mount(
	props: Record<string, unknown> = {},
	attrs: Record<string, unknown> = {}
) {
	return vueMount(ValidationIssues, {
		props,
		attrs
	});
}

describe("k-validation-issues", () => {
	// $el
	describe("element", () => {
		it.rendersAs(mount, Definitions, "k-validation-issues");
		it.acceptsClass(mount);
		it.acceptsStyle(mount);
	});

	// props
	describe("fields prop", () => {
		it("renders a k-definition for each field", () => {
			const wrapper = mount({
				fields: {
					title: { label: "Title", issues: {} },
					slug: { label: "Slug", issues: {} }
				}
			});
			expect(wrapper.findAllComponents(Definition)).toHaveLength(2);
		});

		it("uses field label as the definition term", () => {
			const wrapper = mount({
				fields: {
					title: { label: "Page Title", issues: {} }
				}
			});
			expect(wrapper.findComponent(Definition).props()).toMatchObject({
				term: "Page Title"
			});
		});

		it("renders issues from field.issues", () => {
			const wrapper = mount({
				fields: {
					title: {
						label: "Title",
						issues: {
							required: "Title is required",
							minLength: "Title is too short"
						}
					}
				}
			});
			const items = wrapper.findAll("li");
			expect(items).toHaveLength(2);
			expect(items[0].text()).toBe("Title is required");
			expect(items[1].text()).toBe("Title is too short");
		});

		it("falls back to field.message when issues is absent", () => {
			const wrapper = mount({
				fields: {
					slug: {
						label: "Slug",
						message: ["Slug must be lowercase", "Slug is too long"]
					}
				}
			});
			const items = wrapper.findAll("li");
			expect(items).toHaveLength(2);
			expect(items[0].text()).toBe("Slug must be lowercase");
			expect(items[1].text()).toBe("Slug is too long");
		});

		it("renders no definitions when fields is empty", () => {
			const wrapper = mount({ fields: {} });
			expect(wrapper.findAllComponents(Definition)).toHaveLength(0);
		});

		it("lists the issues in a negative checklist", () => {
			const wrapper = mount({
				fields: {
					title: { label: "Title", issues: { required: "Title is required" } }
				}
			});
			expect(wrapper.findComponent(Checklist).props()).toMatchObject({
				theme: "negative"
			});
		});
	});
});
