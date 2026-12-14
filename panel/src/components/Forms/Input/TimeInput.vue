<script>
import DateInput from "./DateInput.vue";

export const IsoTimeProps = {
	props: {
		/**
		 * The last allowed time as ISO time string, e.g. `22:30:00`
		 */
		max: String,
		/**
		 * The first allowed time as ISO time string, e.g. `01:30:00`
		 */
		min: String,
		/**
		 * Value must be provided as ISO time string, e.g. `22:33:00`
		 */
		value: String
	}
};

export const props = {
	mixins: [IsoTimeProps],
	props: {
		/**
		 * Format to parse and display the time, e.g. `hh:mm a`
		 * @values HH, H, hh, h, mm, m, ss, s, a
		 */
		display: {
			type: String,
			default: "HH:mm"
		},
		/**
		 * Rounding to the nearest step.
		 * Requires an object with a `unit`
		 * and a `size` key, e.g. `{ unit: 'second', size: 15 }`
		 */
		step: {
			type: Object,
			default() {
				return {
					size: 5,
					unit: "minute"
				};
			}
		},
		type: {
			type: String,
			default: "time"
		}
	}
};

/**
 * Form input to handle a time value.
 *
 * Extends `k-date-input` and makes sure that values
 * get parsed and emitted as time-only ISO string `HH:mm:ss`
 *
 * @example
 * <k-input :value="time" @input="time = $event" name="time" type="time" />
 *
 * @copyright Bastian Allgeier
 * @license   https://getkirby.com/license
 */
export default {
	mixins: [DateInput, props],
	computed: {
		/**
		 * Use the time part for handling input values
		 * @returns {string}
		 */
		inputType() {
			return "time";
		}
	}
};
</script>

<style>
.k-time-input:disabled::placeholder {
	opacity: 0;
}
</style>
