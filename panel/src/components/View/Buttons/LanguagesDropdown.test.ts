import { beforeEach, describe, expect, it, vi } from "@test/unit";
import { flushPromises, mount as vueMount } from "@vue/test-utils";
import { defineComponent, type PropType } from "vue";
import Button from "@/components/Navigation/Button.vue";
import LanguagesDropdown from "./LanguagesDropdown.vue";

type Language = { code: string; current: boolean; text: string };

const languages: Language[] = [
	{ code: "en", current: true, text: "English" },
	{ code: "de", current: false, text: "Deutsch" }
];

/**
 * Renders the `item` slot for each option, like k-dropdown
 */
const Dropdown = defineComponent({
	props: { options: Array as PropType<Language[]> },
	render() {
		return this.options?.map((item, index) =>
			this.$slots.item?.({ item, index })
		);
	}
});

function mount(props = {}, attrs = {}, components = {}) {
	return vueMount(LanguagesDropdown, {
		props,
		attrs,
		global: {
			components: { "k-dropdown": Dropdown, ...components }
		}
	});
}

/**
 * Clicks the dropdown item of a language
 */
async function select(wrapper: ReturnType<typeof mount>, code: string) {
	await wrapper
		.find(`.k-languages-dropdown-item[code="${code}"]`)
		.trigger("click");
	await flushPromises();
}

describe("k-languages-dropdown", () => {
	beforeEach(() => {
		vi.spyOn(window.panel.dropdown, "openAsync").mockReturnValue(
			languages as never
		);
	});

	// $el
	describe("element", () => {
		it.rendersAs(mount, "DIV", "k-languages-dropdown");
		it.acceptsClass(mount);
		it.acceptsStyle(mount);
	});

	// props
	describe("options prop", () => {
		it("renders an item for each language", () => {
			const wrapper = mount({ options: "languages" });
			const codes = wrapper
				.findAll(".k-languages-dropdown-item-code")
				.map((code) => code.text());

			expect(window.panel.dropdown.openAsync).toHaveBeenCalledWith("languages");
			expect(codes).toStrictEqual(["EN", "DE"]);
		});
	});

	// computed
	describe("changesBadge computed", () => {
		// the real k-button renders the badge
		const components = { "k-button": Button };

		it("is red when the content is locked", () => {
			window.panel.view.props.lock = { isLocked: true };
			const wrapper = mount({ hasDiff: true }, {}, components);
			const badge = wrapper.find(".k-button-badge");

			expect(badge.attributes("data-theme")).toBe("red");
		});

		it("is orange for unsaved changes", () => {
			const wrapper = mount({ hasDiff: true }, {}, components);
			const badge = wrapper.find(".k-button-badge");

			expect(badge.attributes("data-theme")).toBe("orange");
		});

		it("is not shown without changes", () => {
			window.panel.view.props.lock = { isLocked: true };
			const wrapper = mount({ hasDiff: false }, {}, components);
			expect(wrapper.find(".k-button-badge").exists()).toBe(false);
		});
	});

	// methods
	describe("change()", () => {
		it("does nothing when selecting the current language", async () => {
			const unlock = vi.spyOn(window.panel.content, "unlock");
			const reload = vi.spyOn(window.panel, "reload");
			const wrapper = mount();
			await select(wrapper, "en");

			expect(unlock).not.toHaveBeenCalled();
			expect(reload).not.toHaveBeenCalled();
		});

		it("releases the lock and reloads when switching language", async () => {
			const unlock = vi
				.spyOn(window.panel.content, "unlock")
				.mockResolvedValue(true);
			const reload = vi.spyOn(window.panel, "reload");
			const wrapper = mount();
			await select(wrapper, "de");

			expect(unlock).toHaveBeenCalledOnce();
			expect(reload).toHaveBeenCalledWith({
				query: { language: "de" }
			});

			// the lock must be released before the reload, otherwise the
			// unlock request would be sent for the new language
			expect(unlock.mock.invocationCallOrder[0]).toBeLessThan(
				reload.mock.invocationCallOrder[0]
			);
		});

		it("aborts the switch when the lock was not released", async () => {
			// `unlock` resolves with false when the pending changes could not be
			// written first, because the view got locked or a newer save took
			// over. Both are already reported, so no second error must be shown.
			// Staying on the current language keeps both the changes and the
			// lock, so nothing is lost and the switch can simply be repeated
			const unlock = vi
				.spyOn(window.panel.content, "unlock")
				.mockResolvedValue(false);
			const error = vi.spyOn(window.panel, "error");
			const reload = vi.spyOn(window.panel, "reload");
			const wrapper = mount();
			await select(wrapper, "de");

			expect(unlock).toHaveBeenCalledOnce();
			expect(error).not.toHaveBeenCalled();
			expect(reload).not.toHaveBeenCalled();
		});

		it("aborts the switch and reports when unlocking throws", async () => {
			// genuine failures still reach the regular error handler
			const error = new Error("Offline");
			vi.spyOn(window.panel.content, "unlock").mockRejectedValue(error);
			const report = vi.spyOn(window.panel, "error");
			const reload = vi.spyOn(window.panel, "reload");
			const wrapper = mount();
			await select(wrapper, "de");

			expect(report).toHaveBeenCalledWith(error);
			expect(reload).not.toHaveBeenCalled();
		});
	});
});
