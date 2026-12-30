import type { ComponentPublicInstance } from "vue";
import Extension from "../Extension";
import type WriterToolbar from "../Toolbar.vue";

type Writer = ComponentPublicInstance & {
	$refs: { toolbar?: InstanceType<typeof WriterToolbar> };
};

/**
 * Minimal Writer ProseMirror extension to show/hide
 * the toolbar when the selection changes
 *
 * All the major logic is handled by <k-writer-toolbar> directly
 *
 * @copyright Bastian Allgeier
 * @license   https://getkirby.com/license
 */
export default class Toolbar extends Extension {
	private readonly writer: Writer;

	constructor(writer: Writer) {
		super();
		this.writer = writer;
	}

	get component() {
		return this.writer.$refs.toolbar;
	}

	override init(): void {
		this.editor.on("deselect", () => this.component?.close());
		this.editor.on("select", ({ hasChanged }) => {
			/**
			 * If the selection did not change,
			 * it does not need to be repositioned,
			 * but the marks still need to be updated
			 */
			if (hasChanged !== true) {
				return;
			}

			this.component?.open();
		});
	}

	get name() {
		return "toolbar";
	}

	override get type() {
		return "toolbar";
	}
}
