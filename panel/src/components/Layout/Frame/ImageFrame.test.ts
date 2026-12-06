import { describe, expect, it, vi } from "@test/unit";
import {
	flushPromises,
	mount as vueMount,
	type VueWrapper
} from "@vue/test-utils";
import type { ComponentPublicInstance } from "vue";
import ImageFrame from "./ImageFrame.vue";

type Props = Record<string, unknown>;

function mount(props: Props = {}, attrs: Props = {}) {
	return vueMount(ImageFrame, {
		props,
		attrs
	}) as unknown as VueWrapper<ComponentPublicInstance<Props>>;
}

describe("k-image-frame", () => {
	// $el
	describe("element", () => {
		it.rendersAs(mount, "K-FRAME", "k-image-frame");
		it.acceptsClass(mount);
		it.acceptsStyle(mount);
		it.inheritsNoAttrs(mount);

		it("passes props to k-frame", () => {
			const wrapper = mount({ ratio: "16/9", theme: "positive" });

			expect(wrapper.attributes("element")).toBe("figure");
			expect(wrapper.attributes("ratio")).toBe("16/9");
			expect(wrapper.attributes("theme")).toBe("positive");
		});
	});

	// props
	describe("alt prop", () => {
		it("renders the alt text", () => {
			const wrapper = mount({ src: "/image.jpg", alt: "A cat" });
			const img = wrapper.find("img");
			expect(img.attributes("alt")).toBe("A cat");
		});

		it("falls back to an empty alt attribute", () => {
			const wrapper = mount({ src: "/image.jpg" });
			const img = wrapper.find("img");
			expect(img.attributes("alt")).toBe("");
		});
	});

	describe("file prop", () => {
		it("resolves the image for a file id", async () => {
			vi.spyOn(window.panel, "get").mockResolvedValue({
				items: [
					{ alt: "A cat", image: { src: "/cat.jpg", srcset: "/cat.jpg 1x" } }
				]
			});

			const wrapper = mount({ file: "file://cat" });
			await flushPromises();
			const img = wrapper.find("img");

			expect(img.attributes("src")).toBe("/cat.jpg");
			expect(img.attributes("srcset")).toBe("/cat.jpg 1x");
			expect(img.attributes("alt")).toBe("A cat");
		});

		it("requests the file with ratio and cover", async () => {
			const get = vi.spyOn(window.panel, "get").mockResolvedValue({});
			mount({ file: "file://cat", ratio: "16/9", cover: true });
			await flushPromises();

			expect(get).toHaveBeenCalledWith("items/files", {
				query: {
					layout: "auto",
					image: JSON.stringify({ ratio: "16/9", cover: true }),
					items: "file://cat"
				}
			});
		});

		it("renders no img when the file cannot be resolved", async () => {
			vi.spyOn(window.panel, "get").mockResolvedValue({ items: [null] });

			const wrapper = mount({ file: "file://cat" });
			await flushPromises();

			expect(wrapper.find("img").exists()).toBe(false);
		});

		it("is overridden by explicit src and alt props", async () => {
			vi.spyOn(window.panel, "get").mockResolvedValue({
				items: [{ alt: "A cat", image: { src: "/cat.jpg" } }]
			});

			const wrapper = mount({
				file: "file://cat",
				src: "/dog.jpg",
				alt: "A dog"
			});
			await flushPromises();
			const img = wrapper.find("img");

			expect(img.attributes("src")).toBe("/dog.jpg");
			expect(img.attributes("alt")).toBe("A dog");
		});
	});

	describe("lazy prop", () => {
		it("loads lazily by default", () => {
			const wrapper = mount({ src: "/image.jpg" });
			const img = wrapper.find("img");
			expect(img.attributes("loading")).toBe("lazy");
		});

		it("loads eagerly when false", () => {
			const wrapper = mount({ src: "/image.jpg", lazy: false });
			const img = wrapper.find("img");
			expect(img.attributes("loading")).toBe("eager");
		});
	});

	describe("src prop", () => {
		it("renders an img", () => {
			const wrapper = mount({ src: "/image.jpg" });
			const img = wrapper.find("img");

			expect(img.attributes("src")).toBe("/image.jpg");
			expect(img.attributes("decoding")).toBe("async");
		});

		it("renders no img when unset", () => {
			const wrapper = mount();
			expect(wrapper.find("img").exists()).toBe(false);
		});
	});

	describe("srcset prop", () => {
		it("renders the srcset attribute", () => {
			const wrapper = mount({
				src: "/image.jpg",
				srcset: "/image.jpg 1x, /image@2x.jpg 2x"
			});
			const img = wrapper.find("img");

			expect(img.attributes("srcset")).toBe("/image.jpg 1x, /image@2x.jpg 2x");
		});
	});

	// computed
	describe("resolvedSizes computed", () => {
		it("lets the browser measure a lazy image", () => {
			const wrapper = mount({ src: "/image.jpg" });
			const img = wrapper.find("img");
			expect(img.attributes("sizes")).toBe("auto");
		});

		it("omits sizes for an eager image", () => {
			const wrapper = mount({ src: "/image.jpg", lazy: false });
			const img = wrapper.find("img");
			expect(img.attributes("sizes")).toBeUndefined();
		});

		it("omits sizes for an intrinsic image", () => {
			const wrapper = mount({ src: "/image.jpg", ratio: "intrinsic" });
			const img = wrapper.find("img");
			expect(img.attributes("sizes")).toBeUndefined();
		});

		it("keeps an explicit sizes prop", () => {
			const wrapper = mount({ src: "/image.jpg", sizes: "50vw" });
			const img = wrapper.find("img");
			expect(img.attributes("sizes")).toBe("50vw");
		});

		it("keeps an explicit sizes prop for an intrinsic image", () => {
			const wrapper = mount({
				ratio: "intrinsic",
				sizes: "50vw",
				src: "/image.jpg"
			});
			const img = wrapper.find("img");
			expect(img.attributes("sizes")).toBe("50vw");
		});
	});

	// methods
	describe("fetch()", () => {
		it("fetches again when the file changes", async () => {
			vi.spyOn(window.panel, "get")
				.mockResolvedValueOnce({ items: [{ image: { src: "/cat.jpg" } }] })
				.mockResolvedValueOnce({ items: [{ image: { src: "/dog.jpg" } }] });

			const wrapper = mount({ file: "file://cat" });
			await wrapper.setProps({ file: "file://dog" });
			await flushPromises();

			expect(wrapper.find("img").attributes("src")).toBe("/dog.jpg");
		});

		it("drops a response that arrives after the file changed", async () => {
			const cat = Promise.withResolvers();
			vi.spyOn(window.panel, "get")
				.mockReturnValueOnce(cat.promise as never)
				.mockResolvedValueOnce({ items: [{ image: { src: "/dog.jpg" } }] });

			const wrapper = mount({ file: "file://cat" });
			await wrapper.setProps({ file: "file://dog" });
			await flushPromises();

			cat.resolve({ items: [{ image: { src: "/cat.jpg" } }] });
			await flushPromises();

			expect(wrapper.find("img").attributes("src")).toBe("/dog.jpg");
		});
	});

	// events
	describe("dragstart event", () => {
		it("prevents dragging the image out of the frame", () => {
			const wrapper = mount({ src: "/image.jpg" });
			const img = wrapper.find("img");
			const event = new Event("dragstart", { cancelable: true });
			img.element.dispatchEvent(event);
			expect(event.defaultPrevented).toBe(true);
		});
	});
});
