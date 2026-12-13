<template>
	<k-panel class="k-preview-view k-remote-preview-view">
		<header class="k-preview-view-header">
			<k-headline class="k-preview-headline">
				<k-icon :type="$panel.isLoading ? 'loader' : 'git-branch'" />
				<span class="k-remote-preview-view-label">
					{{ $t("version.changes") }}
				</span>
				<span v-if="scale < 1" class="k-preview-browser-scale">
					{{ $helper.number.format(scale, { style: "percent" }) }}
				</span>
			</k-headline>

			<k-preview-sizes :current="size" :sizes="sizes" @change="onSize" />

			<k-button-group>
				<k-button
					:aria-checked="isPinned"
					:title="$t('preview.browser.pin')"
					:theme="isPinned ? 'info' : 'passive'"
					icon="pushpin"
					role="switch"
					size="sm"
					variant="filled"
					@click="togglePin"
				/>
				<k-button
					:responsive="true"
					:title="$t('back')"
					icon="cancel-small"
					size="sm"
					variant="filled"
					@click="exit"
				/>
			</k-button-group>
		</header>

		<main :style="gridStyles" class="k-preview-view-grid">
			<k-preview-browser
				ref="browser"
				:is-pinned="isPinned"
				:src="src.changes"
				:viewport="viewport"
				@navigate="onBrowserNavigate"
				@pin="togglePin"
				@scale="scale = $event"
			/>
		</main>

		<k-panel-notifications />
	</k-panel>
</template>

<script>
import { Preview } from "./PreviewView.vue";

/**
 * @copyright Bastian Allgeier
 * @license   https://getkirby.com/license
 */
export default {
	mixins: [Preview],
	data() {
		return {
			// the browser's scale, shown in the header
			scale: 1
		};
	},
	computed: {
		viewport() {
			// a single browser shows the sizes at any width
			return this.pixels(this.sizes[this.size].width);
		}
	},
	mounted() {
		// open op channel to preview window with form fields
		this.channel = new BroadcastChannel("preview$" + this.id);

		this.channel.addEventListener("message", (event) => {
			if (event.data.on === "host:changes") {
				return this.onChanges();
			}
			if (event.data.on === "host:view") {
				return this.onViewNavigate(event.data.url);
			}
			if (event.data.on === "remote:exit") {
				return this.exit();
			}
		});

		// when window is closed, let preview view know
		window.addEventListener("beforeunload", () => {
			this.announce("remote:exit");
			// in case this is a window reload, redirect to frontend
			// as the connection to the original preview view is lost
			window.setTimeout(() => (window.location = this.src.changes), 50);
		});
	},
	methods: {
		exit() {
			this.announce("remote:exit");
			window.close();
		},
		onBrowserNavigate({ browser = null, view = null }) {
			Preview.methods.onBrowserNavigate.call(this, { browser, view });
			this.announce("remote:browser", { browser, view });
		},
		async onViewNavigate(url) {
			Preview.methods.onViewNavigate.call(this, url + "/remote");
		},
		togglePin() {
			Preview.methods.togglePin.call(this);
			this.announce("remote:reload");
		}
	}
};
</script>

<style>
.k-remote-preview-view-title {
	display: flex;
	gap: var(--spacing-2);
	padding-inline: var(--button-padding);
}

/* one browser at the selected size, also on narrow screens */
.k-remote-preview-view .k-preview-view-grid {
	grid-template-columns: min(var(--preview-width), 100%);
	justify-content: space-around;
}

@media screen and (width < 60rem) {
	/* the version label gives way to the sizes */
	.k-remote-preview-view .k-preview-view-header {
		grid-template-columns: minmax(0, 1fr) auto auto;
	}
	.k-remote-preview-view .k-preview-headline {
		max-width: 100%;
	}
	.k-remote-preview-view-label {
		overflow: hidden;
		text-overflow: ellipsis;
		white-space: nowrap;
	}
}
</style>
