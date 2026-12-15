<script>
/**
 * Prints the exceptions of the update check to the console
 *
 * @copyright Bastian Allgeier
 * @license   https://getkirby.com/license
 * @since     7.0.0
 * @internal
 */
export default {
	props: {
		exceptions: {
			type: Array,
			default: () => []
		}
	},
	mounted() {
		if (this.exceptions.length > 0) {
			console.info(
				"The following errors occurred during the update check of Kirby and/or plugins:"
			);
			this.exceptions.map((exception) => console.warn(exception));
			console.info("End of errors from the update check.");
		}
	},
	render() {
		return null;
	}
};
</script>
