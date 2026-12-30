import {
	beforeEach,
	describe,
	expect,
	it,
	type MockInstance,
	vi
} from "@test/unit";
import { flushPromises, mount as vueMount } from "@vue/test-utils";
import VideoFrame from "@/components/Layout/Frame/VideoFrame.vue";
import Figure from "../Elements/BlockFigure.vue";
import Video from "./Video.vue";

const file = "file://a";
let get: MockInstance;

function mount(props = {}, attrs = {}) {
	return vueMount(Video, {
		props: {
			content: { location: "web", url: "https://youtu.be/a" },
			...props
		},
		attrs,
		global: { stubs: { "k-video-frame": true } }
	});
}

function figure(wrapper: ReturnType<typeof mount>) {
	return wrapper.findComponent(Figure);
}

function frame(wrapper: ReturnType<typeof mount>) {
	return wrapper.findComponent(VideoFrame);
}

describe("k-block-type-video", () => {
	beforeEach(() => {
		get = vi.spyOn(window.panel, "get");
	});

	// $el
	describe("element", () => {
		it.rendersAs(mount, Figure, "k-block-type-video-figure");
		it.inheritsNoAttrs(mount);

		it("renders a figure with a video placeholder", () => {
			expect(figure(mount()).props()).toMatchObject({
				caption: undefined,
				captionMarks: true,
				disabled: false,
				emptyIcon: "video",
				emptyText: "field.blocks.video.placeholder …",
				isEmpty: false
			});
		});
	});

	// props
	describe("content prop", () => {
		it("embeds an external video", () => {
			expect(frame(mount()).props()).toMatchObject({
				controls: undefined,
				element: "div",
				file: undefined,
				poster: undefined,
				url: "https://youtu.be/a"
			});
		});

		it("plays a file from Kirby", async () => {
			get.mockResolvedValueOnce({ items: [{ url: "/media/p.jpg" }] });

			const wrapper = mount({
				content: {
					controls: true,
					location: "kirby",
					poster: ["file://p"],
					url: "https://youtu.be/a",
					video: [file]
				}
			});
			await flushPromises();

			expect(get).toHaveBeenCalledWith("items/files", {
				query: { items: ["/@/file/p"] }
			});
			expect(frame(wrapper).props()).toMatchObject({
				controls: true,
				element: "div",
				file,
				poster: "/media/p.jpg",
				url: undefined
			});
		});

		it("skips the poster for an external video", async () => {
			const wrapper = mount({
				content: {
					location: "web",
					poster: ["file://p"],
					url: "https://youtu.be/a"
				}
			});
			await flushPromises();

			expect(get).not.toHaveBeenCalled();
			expect(frame(wrapper).props()).toMatchObject({ poster: undefined });
		});

		it("is empty without url", () => {
			const wrapper = mount({ content: { location: "web" } });
			expect(figure(wrapper).props("isEmpty")).toBe(true);
		});

		it("is empty without file from Kirby", () => {
			const wrapper = mount({
				content: { location: "kirby", url: "https://youtu.be/a" }
			});
			expect(figure(wrapper).props("isEmpty")).toBe(true);
		});

		it("shows the caption", () => {
			const wrapper = mount({
				content: { caption: "Hello", url: "https://youtu.be/a" },
				fieldset: {
					tabs: { content: { fields: { caption: { marks: ["bold"] } } } }
				}
			});
			expect(figure(wrapper).props()).toMatchObject({
				caption: "Hello",
				captionMarks: ["bold"]
			});
		});
	});

	describe("disabled prop", () => {
		it("disables the figure", () => {
			expect(figure(mount({ disabled: true })).props("disabled")).toBe(true);
		});
	});

	// methods
	describe("fetchPoster()", () => {
		it("drops a response that arrives after the poster changed", async () => {
			const cat = Promise.withResolvers();
			get.mockReturnValueOnce(cat.promise as never);
			get.mockResolvedValueOnce({ items: [{ url: "/media/dog.jpg" }] });

			const content = { location: "kirby", video: [file] };
			const wrapper = mount({
				content: { ...content, poster: ["file://cat"] }
			});
			await wrapper.setProps({
				content: { ...content, poster: ["file://dog"] }
			} as never);
			await flushPromises();

			cat.resolve({ items: [{ url: "/media/cat.jpg" }] });
			await flushPromises();

			expect(frame(wrapper).props()).toMatchObject({
				poster: "/media/dog.jpg"
			});
		});
	});

	// events
	describe("open event", () => {
		it("emits open", () => {
			const wrapper = mount();
			figure(wrapper).vm.$emit("open");
			expect(wrapper.emitted("open")).toHaveLength(1);
		});
	});

	describe("update event", () => {
		it("updates the content", () => {
			const wrapper = mount();
			figure(wrapper).vm.$emit("update", { caption: "Hi" });
			expect(wrapper.emitted("update")).toStrictEqual([
				[{ caption: "Hi", location: "web", url: "https://youtu.be/a" }]
			]);
		});
	});
});
