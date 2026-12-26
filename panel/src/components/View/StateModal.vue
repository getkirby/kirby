<template>
	<component
		:is="modal.component"
		v-for="modal in state.history.milestones"
		:key="modal.id"
		v-bind="props(modal)"
		:visible="true"
		class="k-state-modal"
		v-on="listeners(modal)"
	/>
</template>

<script>
/**
 * Base for `<k-state-dialog>` and `<k-state-drawer>`. Renders all
 * open modals, so that previous ones stay mounted below a nested one.
 *
 * @copyright Bastian Allgeier
 * @license   https://getkirby.com/license
 * @since     6.0.5
 * @internal
 */
export default {
	computed: {
		state() {
			return null;
		}
	},
	methods: {
		isCurrent(modal) {
			return this.state.id === modal.id;
		},
		listeners(modal) {
			if (this.isCurrent(modal) === true) {
				return this.state.listeners();
			}

			return {
				...modal.on,
				input: (value) => {
					modal.props.value = value;
					modal.on.input?.(value);
				}
			};
		},
		props(modal) {
			return this.isCurrent(modal) === true ? this.state.props : modal.props;
		}
	}
};
</script>

<style>
.k-state-modal:not(:last-child) {
	display: none;
}
</style>
