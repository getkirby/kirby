<template>
	<k-panel class="k-preview-view k-remote-preview-view">
		<header class="k-preview-view-header">
			<k-headline class="k-preview-headline">
				<k-icon :type="$panel.isLoading ? 'loader' : 'git-branch'" />
				<span class="k-remote-preview-view-label">
					{{ $t("version.changes") }}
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
				:size="sizes[size]"
				:src="src.changes"
				:viewport="viewport"
				@navigate="onBrowserNavigate"
				@pin="togglePin"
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
	mounted() {
		this.connect({
			"host:changes": this.onChanges,
			"host:view": ({ url }) => this.onViewNavigate(url),
			"remote:exit": this.exit
		});

		this.$events.on("beforeunload", this.onBeforeUnload);
	},
	unmounted() {
		this.$events.off("beforeunload", this.onBeforeUnload);

		this.announce("remote:exit");
		this.channel.close();
	},
	methods: {
		exit() {
			this.announce("remote:exit");
			window.close();
		},
		onBeforeUnload() {
			// when window is closed, let preview view know
			this.announce("remote:exit");
			// in case this is a window reload, redirect to frontend
			// as the connection to the original preview view is lost
			window.setTimeout(() => (window.location = this.src.changes), 50);
		},
		onBrowserNavigate({ browser = null, view = null }) {
			Preview.methods.onBrowserNavigate.call(this, { browser, view });
			this.announce("remote:browser", { browser, view });
		},
		onViewNavigate(url) {
			return Preview.methods.onViewNavigate.call(this, url + "/remote");
		},
		togglePin() {
			Preview.methods.togglePin.call(this);
			this.announce("remote:reload");
		}
	}
};
</script>

<style>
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
