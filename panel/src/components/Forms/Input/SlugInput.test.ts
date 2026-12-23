import { beforeEach, describe, expect, it } from "@test/unit";
import { mount as vueMount } from "@vue/test-utils";
import SlugInput from "./SlugInput.vue";
import StringInput from "./StringInput.vue";

function mount(props = {}, attrs = {}) {
	return vueMount(SlugInput, {
		props,
		attrs,
		// focus and selection only work on connected elements
		attachTo: document.body
	});
}

// passes each emitted slug back as value, like a form does
function bound(props = {}) {
	const wrapper = mount({
		...props,
		onInput: (value: string) => wrapper.setProps({ value } as never)
	});

	return wrapper;
}

describe("k-slug-input", () => {
	beforeEach(() => {
		window.panel.system.set({ ascii: { ß: "ss" }, slugs: { ö: "oe" } });
	});

	// $el
	describe("element", () => {
		it.rendersAs(mount, StringInput, "k-slug-input");
		it.acceptsClass(mount);
		it.acceptsStyle(mount);
		it.inheritsNoAttrs(mount);

		it("renders a k-string-input", () => {
			const wrapper = mount();
			expect(wrapper.classes()).toContain("k-string-input");
		});

		it("turns off autocomplete and spell checking", () => {
			const wrapper = mount({ autocomplete: "on", spellcheck: true });
			expect(wrapper.attributes("autocomplete")).toBe("off");
			expect(wrapper.attributes("spellcheck")).toBe("false");
		});
	});

	// props
	describe("allow prop", () => {
		it("replaces other characters by default", () => {
			const wrapper = mount({ value: "file.txt" });
			expect(wrapper.element.value).toBe("file-txt");
		});

		it("keeps the allowed characters", () => {
			const wrapper = mount({ allow: "a-z0-9.", value: "file.txt" });
			expect(wrapper.element.value).toBe("file.txt");
		});
	});

	describe("value prop", () => {
		it("shows the value as slug", () => {
			const wrapper = mount({ value: "Hello World" });
			expect(wrapper.element.value).toBe("hello-world");
		});
	});

	// watch
	describe("formData watcher", () => {
		function synced(props = {}) {
			return mount({
				formData: { title: "Hello" },
				sync: "title",
				value: "hello",
				...props
			});
		}

		it("emits the slug when the synced field changes", async () => {
			const wrapper = synced();
			await wrapper.setProps({ formData: { title: "Hello World" } } as never);
			expect(wrapper.emitted("input")?.at(-1)).toStrictEqual(["hello-world"]);
		});

		it("ignores changes to other fields", async () => {
			const wrapper = synced();
			const count = wrapper.emitted("input")?.length;
			await wrapper.setProps({
				formData: { text: "Text", title: "Hello" }
			} as never);
			expect(wrapper.emitted("input")?.length).toBe(count);
		});

		it("keeps a custom slug on mount", () => {
			const wrapper = synced({ value: "custom" });
			expect(wrapper.emitted("input")).toBeUndefined();
			expect(wrapper.element.value).toBe("custom");
		});

		it("keeps an empty slug on mount", () => {
			const wrapper = synced({ value: "" });
			expect(wrapper.emitted("input")).toBeUndefined();
			expect(wrapper.element.value).toBe("");
		});

		it("ignores a missing synced field", () => {
			const wrapper = mount({ formData: { text: "Text" }, sync: "title" });
			expect(wrapper.emitted("input")).toBeUndefined();
		});

		it("does not sync without a synced field", () => {
			const wrapper = mount({ formData: { title: "Hello" } });
			expect(wrapper.emitted("input")).toBeUndefined();
		});

		it("does not sync when disabled", async () => {
			const wrapper = synced({ disabled: true });
			await wrapper.setProps({ formData: { title: "Hello World" } } as never);
			expect(wrapper.emitted("input")).toBeUndefined();
		});
	});

	describe("value watcher", () => {
		it("emits the slug of a new value", async () => {
			const wrapper = mount({ value: "hello" });
			await wrapper.setProps({ value: "Hello World" } as never);
			expect(wrapper.emitted("input")).toStrictEqual([["hello-world"]]);
			expect(wrapper.element.value).toBe("hello-world");
		});

		it("emits nothing for a new slug", async () => {
			const wrapper = mount({ value: "hello" });
			await wrapper.setProps({ value: "world" } as never);
			expect(wrapper.emitted("input")).toBeUndefined();
			expect(wrapper.element.value).toBe("world");
		});

		it("emits the slug when only the case changes", async () => {
			const wrapper = mount({ value: "hello" });
			await wrapper.setProps({ value: "Hello" } as never);
			expect(wrapper.emitted("input")).toStrictEqual([["hello"]]);
		});

		it("emits the slug of the first value", async () => {
			const wrapper = mount();
			await wrapper.setProps({ value: "Hello World" } as never);
			expect(wrapper.emitted("input")).toStrictEqual([["hello-world"]]);
		});

		it("clears the input without emitting", async () => {
			const wrapper = mount({ value: "hello" });
			await wrapper.setProps({ value: null } as never);
			expect(wrapper.element.value).toBe("");
			expect(wrapper.emitted("input")).toBeUndefined();
		});

		it("emits nothing for a slug on mount", () => {
			const wrapper = mount({ value: "hello-world" });
			expect(wrapper.emitted("input")).toBeUndefined();
		});

		it("emits nothing for a value that isn't a slug on mount", () => {
			const wrapper = mount({ value: "Hello World" });
			expect(wrapper.emitted("input")).toBeUndefined();
			expect(wrapper.element.value).toBe("hello-world");
		});
	});

	// methods
	describe("focus()", () => {
		it("focuses the input", () => {
			const wrapper = mount();
			wrapper.vm.focus();
			expect(document.activeElement).toBe(wrapper.element);
		});
	});

	describe("onBlur()", () => {
		it("trims the shown slug without emitting it again", async () => {
			const wrapper = mount();
			wrapper.vm.onInput("foo-");
			await wrapper.trigger("blur");
			expect(wrapper.element.value).toBe("foo");
			expect(wrapper.emitted("input")).toStrictEqual([["foo"]]);
		});
	});

	describe("onCompositionEnd()", () => {
		it("waits for the composed character", async () => {
			const wrapper = mount();
			const input = wrapper.find("input");

			await input.trigger("compositionstart");
			await input.setValue("k¨");
			expect(wrapper.element.value).toBe("k¨");
			expect(wrapper.emitted("input")).toBeUndefined();

			wrapper.element.value = "kö";
			await input.trigger("compositionend");
			expect(wrapper.element.value).toBe("koe");
			expect(wrapper.emitted("input")).toStrictEqual([["koe"]]);
		});
	});

	describe("onInput()", () => {
		it("emits the slug of the value", async () => {
			const wrapper = mount();
			wrapper.vm.onInput("Hello World");
			await wrapper.vm.$nextTick();
			expect(wrapper.emitted("input")).toStrictEqual([["hello-world"]]);
			expect(wrapper.element.value).toBe("hello-world");
		});

		it("shows the untrimmed slug but emits it trimmed", async () => {
			const wrapper = mount();
			wrapper.vm.onInput("Hello ");
			await wrapper.vm.$nextTick();
			expect(wrapper.element.value).toBe("hello-");
			expect(wrapper.emitted("input")).toStrictEqual([["hello"]]);
		});

		it("keeps the caret in place", () => {
			const wrapper = mount();
			const input = wrapper.element as HTMLInputElement;

			// "ß" was typed after "a" and becomes "ss"
			input.value = "aßc";
			input.setSelectionRange(2, 2);
			wrapper.vm.onInput(input.value);

			expect(input.value).toBe("assc");
			expect(input.selectionStart).toBe(3);
		});

		it("keeps the caret in place for a repeated separator", () => {
			const wrapper = mount({ value: "foo-bar" });
			const input = wrapper.element as HTMLInputElement;

			input.value = "foo- bar";
			input.setSelectionRange(5, 5);
			wrapper.vm.onInput(input.value);

			expect(input.value).toBe("foo-bar");
			expect(input.selectionStart).toBe(4);
		});
	});

	describe("sluggify()", () => {
		it("applies the slug rules of the language", () => {
			window.panel.language.set({ rules: { ö: "o" } });
			const wrapper = mount();
			expect(wrapper.vm.sluggify("Öl")).toBe("ol");
		});

		it("falls back to the slug rules of the system", () => {
			const wrapper = mount();
			expect(wrapper.vm.sluggify("Öl")).toBe("oel");
		});

		it("applies the ascii rules", () => {
			const wrapper = mount();
			expect(wrapper.vm.sluggify("Straße")).toBe("strasse");
		});
	});

	// events
	describe("input event", () => {
		it("emits the slug of the typed value", async () => {
			const wrapper = mount();
			await wrapper.find("input").setValue("Hello W");
			expect(wrapper.emitted("input")).toStrictEqual([["hello-w"]]);
		});

		it("removes characters that don't change the slug", async () => {
			const wrapper = bound();
			await wrapper.find("input").setValue("hello");
			await wrapper.find("input").setValue("hello!");
			await wrapper.trigger("blur");
			expect(wrapper.element.value).toBe("hello");
			expect(wrapper.emitted("input")).toStrictEqual([["hello"], ["hello"]]);
		});

		it("keeps allowed characters typed at the end", async () => {
			const wrapper = bound({ allow: "a-z0-9_" });
			const input = wrapper.find("input");

			await input.setValue("foo_");
			expect(wrapper.element.value).toBe("foo_");

			await input.setValue("foo_b");
			expect(wrapper.element.value).toBe("foo_b");
			expect(wrapper.emitted("input")?.at(-1)).toStrictEqual(["foo_b"]);
		});
	});
});
