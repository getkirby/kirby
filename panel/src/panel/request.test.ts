import { afterEach, describe, expect, it, vi } from "vitest";
import AuthError from "@/errors/AuthError";
import ExternalRequestError from "@/errors/ExternalRequestError";
import JsonRequestError from "@/errors/JsonRequestError";
import OfflineError from "@/errors/OfflineError";
import RedirectError from "@/errors/RedirectError";
import RequestError from "@/errors/RequestError";
import { HtmlString } from "./html";
import {
	body,
	external,
	globals,
	headers,
	redirect,
	request,
	responder,
	safeFetch
} from "./request";
import { flush, MockXHR } from "@test/unit/xhr";

function jsonResponse(body: unknown, status = 200) {
	return new Response(JSON.stringify(body), {
		status,
		headers: { "Content-Type": "application/json" }
	});
}

function stubFetch(response: Response) {
	const mock = vi.fn().mockResolvedValue(response);
	vi.stubGlobal("fetch", mock);
	return mock;
}

describe("panel.request", () => {
	describe("body()", () => {
		it("should create body from object", () => {
			expect(body({ a: "A" })).toStrictEqual('{"a":"A"}');
		});

		it("should create body from string", () => {
			expect(body("test")).toStrictEqual("test");
		});

		it("should keep FormData as multipart body", () => {
			const formData = new FormData();
			formData.append("a", "A");
			expect(body(formData)).toBe(formData);
		});

		it("should create body from HTMLFormElement", () => {
			const form = document.createElement("form");
			const input = document.createElement("input");
			input.name = "a";
			input.value = "A";
			form.appendChild(input);
			expect(body(form)).toStrictEqual('{"a":"A"}');
		});

		it("should return null for null", () => {
			expect(body(null)).toStrictEqual(null);
		});

		it("should return undefined for undefined", () => {
			expect(body(undefined)).toStrictEqual(undefined);
		});
	});

	describe("external()", () => {
		afterEach(() => {
			vi.restoreAllMocks();
		});

		it("should not send any Panel options", async () => {
			const mock = stubFetch(jsonResponse({}));

			await external("https://example.com/api", {
				csrf: "secret",
				globals: "$language",
				language: "de",
				referrer: "/pages/test",
				translation: "de"
			});

			const req = mock.mock.calls[0][0] as Request;
			expect(req.headers.get("x-csrf")).toStrictEqual(null);
			expect(req.headers.get("x-language")).toStrictEqual(null);
			expect(req.headers.get("x-panel")).toStrictEqual(null);
			expect(req.headers.get("x-panel-globals")).toStrictEqual(null);
			expect(req.headers.get("x-panel-translation")).toStrictEqual(null);
			expect(req.referrer).not.toContain("/pages/test");
		});

		it("should not send a content type without a body", async () => {
			const mock = stubFetch(jsonResponse({}));

			await external("https://example.com/api");

			const req = mock.mock.calls[0][0] as Request;
			expect(req.headers.get("content-type")).toStrictEqual(null);
		});

		it("should send a JSON body with content type", async () => {
			const mock = stubFetch(jsonResponse({}));

			await external("https://example.com/api", {
				method: "POST",
				body: { a: "A" }
			});

			const req = mock.mock.calls[0][0] as Request;
			expect(req.headers.get("content-type")).toStrictEqual("application/json");
			expect(await req.text()).toStrictEqual('{"a":"A"}');
		});

		it("should prefer a custom content type", async () => {
			const mock = stubFetch(jsonResponse({}));

			await external("https://example.com/api", {
				method: "POST",
				body: "Hello",
				headers: { "Content-Type": "text/plain" }
			});

			const req = mock.mock.calls[0][0] as Request;
			expect(req.headers.get("content-type")).toStrictEqual("text/plain");
		});

		it("should add query parameters", async () => {
			const mock = stubFetch(jsonResponse({}));

			await external("https://example.com/api", { query: { search: "Foo" } });

			const req = mock.mock.calls[0][0] as Request;
			expect(req.url).toStrictEqual("https://example.com/api?search=Foo");
		});

		it("should parse a JSON response", async () => {
			stubFetch(jsonResponse({ message: "ok" }));

			const { response } = await external("https://example.com/api");
			expect(response.json).toStrictEqual({ message: "ok" });
			expect(response.text).toStrictEqual('{"message":"ok"}');
		});

		it("should not rewrap <key> payloads into HtmlString instances", async () => {
			stubFetch(jsonResponse({ "<help>": "<b>untrusted</b>" }));

			const { response } = await external("https://example.com/api");
			expect(response.json).toStrictEqual({ "<help>": "<b>untrusted</b>" });
		});

		it("should keep json null for a text response", async () => {
			stubFetch(
				new Response("Hello", { headers: { "Content-Type": "text/plain" } })
			);

			const { response } = await external("https://example.com/api");
			expect(response.json).toStrictEqual(null);
			expect(response.text).toStrictEqual("Hello");
		});

		it("should keep invalid JSON as text", async () => {
			stubFetch(
				new Response("<script>alert(1)</script>", {
					headers: { "Content-Type": "application/json" }
				})
			);

			const { response } = await external("https://example.com/api");
			expect(response.json).toStrictEqual(null);
			expect(response.text).toStrictEqual("<script>alert(1)</script>");
		});

		it("should throw ExternalRequestError for a non-ok response", async () => {
			stubFetch(jsonResponse({ message: "Server Error" }, 500));
			const t = vi.spyOn(window.panel, "t");

			const error = await external("https://example.com/api").catch((e) => e);
			expect(error).toBeInstanceOf(ExternalRequestError);
			expect(error).not.toBeInstanceOf(RequestError);
			expect(error.message).toStrictEqual("error.request.failed");
			expect(error.response.json).toStrictEqual({ message: "Server Error" });
			expect(t).toHaveBeenCalledWith("error.request.failed", {
				url: "https://example.com/api"
			});
		});

		it("should not let the response pick the error dialog", async () => {
			stubFetch(
				jsonResponse(
					{
						message: "Please log in again",
						key: "error.form.incomplete",
						exception: "Kirby\\Exception\\FormValidationException",
						details: { password: { label: "Password", message: ["Required"] } },
						editor: "https://example.org",
						trace: [{ url: "javascript:alert(1)" }]
					},
					500
				)
			);

			const error = await external("https://example.com/api").catch((e) => e);
			expect(error.message).toStrictEqual("error.request.failed");
			expect(error.key).toStrictEqual(undefined);
			expect(error.details).toStrictEqual(undefined);
			expect(error.dialog).toStrictEqual(undefined);
		});

		it("should throw ExternalRequestError for a non-ok text response", async () => {
			stubFetch(new Response("Nope", { status: 500 }));

			await expect(external("https://example.com/api")).rejects.toThrow(
				"error.request.failed"
			);
		});

		it("should not go offline on network failure", async () => {
			const error = new TypeError("Failed to fetch");
			vi.stubGlobal("fetch", vi.fn().mockRejectedValue(error));

			await expect(external("https://example.com/api")).rejects.toBe(error);
		});
	});

	describe("globals()", () => {
		it("should create globals from string", () => {
			expect(globals("$language")).toStrictEqual("$language");
		});

		it("should create globals from array", () => {
			expect(globals(["$language", "$user"])).toStrictEqual("$language,$user");
		});

		it("should return undefined for empty array", () => {
			expect(globals([])).toStrictEqual(undefined);
		});

		it("should return undefined without input", () => {
			expect(globals()).toStrictEqual(undefined);
		});
	});

	describe("headers()", () => {
		it("should create default headers", () => {
			expect(headers()).toStrictEqual({
				"content-type": "application/json",
				"x-panel": "true"
			});
		});

		it("should lowercase custom header keys", () => {
			const result = headers({ "X-Foo": "test" });
			expect(result).toHaveProperty("x-foo", "test");
			expect(result).not.toHaveProperty("X-Foo");
		});

		it("should add custom headers", () => {
			expect(headers({ "x-foo": "test" })).toStrictEqual({
				"content-type": "application/json",
				"x-panel": "true",
				"x-foo": "test"
			});
		});

		it("should set options", () => {
			expect(
				headers(
					{},
					{
						csrf: "dev",
						globals: ["$language"],
						language: "de",
						referrer: "/test",
						translation: "fr"
					}
				)
			).toStrictEqual({
				"content-type": "application/json",
				"x-csrf": "dev",
				"x-language": "de",
				"x-panel": "true",
				"x-panel-globals": "$language",
				"x-panel-referrer": "/test",
				"x-panel-translation": "fr"
			});
		});

		it("should not set the language header without a language", () => {
			expect(headers({}, { language: null })).not.toHaveProperty("x-language");
		});

		it("should not set the content type for FormData", () => {
			expect(
				headers({ "Content-Type": "text/plain" }, { body: new FormData() })
			).not.toHaveProperty("content-type");
		});
	});

	describe("redirect()", () => {
		it("should throw RedirectError with the target url", () => {
			let caught: unknown;
			expect(() => {
				try {
					redirect("/test");
				} catch (e) {
					caught = e;
					throw e;
				}
			}).toThrow(RedirectError);
			expect((caught as RedirectError).url).toContain("/test");
		});
	});

	describe("request()", () => {
		it("should redirect cross-origin requests", async () => {
			await expect(request("https://example.com/api")).rejects.toThrow(
				RedirectError
			);
		});

		it("should fetch cross-origin requests when external", async () => {
			const mock = stubFetch(jsonResponse({ message: "ok" }));

			const { response } = await request("https://example.com/api", {
				csrf: "secret",
				external: true
			});

			const req = mock.mock.calls[0][0] as Request;
			expect(req.headers.get("x-csrf")).toStrictEqual(null);
			expect(response.json).toStrictEqual({ message: "ok" });
		});

		it("should send Panel headers for same-origin requests", async () => {
			const mock = stubFetch(jsonResponse({ message: "ok" }));

			await request("/api/test", { csrf: "secret" });

			const req = mock.mock.calls[0][0] as Request;
			expect(req.headers.get("x-panel")).toStrictEqual("true");
			expect(req.headers.get("x-csrf")).toStrictEqual("secret");
		});

		it("should report the upload progress", async () => {
			MockXHR.instances = [];
			vi.stubGlobal("XMLHttpRequest", MockXHR);

			const progress = vi.fn();
			const promise = request("/api/files", {
				method: "POST",
				body: new FormData(),
				progress
			});
			await flush();

			MockXHR.instances[0].emitProgress(1, 2);
			MockXHR.instances[0].emitLoad(
				'{"status":"ok"}',
				200,
				"Content-Type: application/json\r\n"
			);

			const { response } = await promise;
			expect(response.json).toStrictEqual({ status: "ok" });
			expect(progress).toHaveBeenCalledWith(50);
		});

		it("should not send to other origins with XMLHttpRequest", async () => {
			MockXHR.instances = [];
			vi.stubGlobal("XMLHttpRequest", MockXHR);

			const promise = request("https://example.com/api/files", {
				method: "POST",
				body: new FormData(),
				progress: () => {}
			});

			await expect(promise).rejects.toThrow(RedirectError);
			expect(MockXHR.instances).toHaveLength(0);
		});

		it("should not use a response from another origin", async () => {
			MockXHR.instances = [];
			vi.stubGlobal("XMLHttpRequest", MockXHR);

			const promise = request("/api/files", {
				method: "POST",
				body: new FormData(),
				progress: () => {}
			});
			await flush();

			MockXHR.instances[0].emitLoad(
				'{"<info>":"<img src=x onerror=alert(1)>"}',
				200,
				"Content-Type: application/json\r\n",
				"https://example.com/steal"
			);

			await expect(promise).rejects.toThrow(OfflineError);
		});
	});

	describe("responder()", () => {
		const req = new Request("https://example.com/api");

		it("should return parsed response for successful JSON", async () => {
			const { response } = await responder(
				req,
				jsonResponse({ message: "ok" })
			);
			expect(response.status).toBe(200);
			expect(response.json).toStrictEqual({ message: "ok" });
			expect(response.text).toStrictEqual(JSON.stringify({ message: "ok" }));
		});

		it("should rewrap <key> payloads into HtmlString instances", async () => {
			const { response } = await responder(
				req,
				jsonResponse({
					dialog: {
						props: {
							"<help>": "<b>trusted</b>",
							text: "plain"
						}
					}
				})
			);

			const props = (response.json.dialog as Record<string, unknown>).props as {
				help: HtmlString;
				text: string;
			};

			expect(props.help).toBeInstanceOf(HtmlString);
			expect(props.help.toString()).toBe("<b>trusted</b>");
			expect(props.text).toBe("plain");
		});

		it("should throw JsonRequestError for invalid JSON", async () => {
			const raw = new Response("not-json", {
				status: 200,
				headers: { "Content-Type": "application/json" }
			});
			await expect(responder(req, raw)).rejects.toThrow(JsonRequestError);
		});

		it("should rethrow AbortError without wrapping in JsonRequestError", async () => {
			const abortError = Object.assign(new Error("Aborted"), {
				name: "AbortError"
			});
			const raw = new Response(null, {
				status: 200,
				headers: { "Content-Type": "application/json" }
			});
			vi.spyOn(raw, "text").mockRejectedValue(abortError);
			await expect(responder(req, raw)).rejects.toThrow("Aborted");
			await expect(responder(req, raw)).rejects.not.toThrow(JsonRequestError);
		});

		it("should redirect on non-JSON content type", async () => {
			const raw = new Response("<html>", {
				status: 200,
				headers: { "Content-Type": "text/html" }
			});
			await expect(responder(req, raw)).rejects.toThrow(RedirectError);
		});

		it("should throw JsonRequestError for a non-JSON error response", async () => {
			const raw = new Response("<html>Request Entity Too Large</html>", {
				status: 413,
				headers: { "Content-Type": "text/html" }
			});

			const error = (await responder(req, raw).catch(
				(reason) => reason
			)) as JsonRequestError;

			expect(error).toBeInstanceOf(JsonRequestError);
			expect(error.response.status).toBe(413);
			expect(error.response.text).toBe("<html>Request Entity Too Large</html>");
		});

		it("should throw AuthError for 401", async () => {
			await expect(
				responder(req, jsonResponse({ message: "Unauthenticated" }, 401))
			).rejects.toThrow(AuthError);
		});

		it("should throw RequestError for non-ok response", async () => {
			await expect(
				responder(req, jsonResponse({ message: "Server Error" }, 500))
			).rejects.toThrow(RequestError);
		});
	});

	describe("safeFetch()", () => {
		it("should throw OfflineError on network failure", async () => {
			vi.stubGlobal(
				"fetch",
				vi.fn().mockRejectedValue(new Error("Network error"))
			);
			const req = new Request("https://example.com/api");
			await expect(safeFetch(req)).rejects.toThrow(OfflineError);
		});

		it("should rethrow AbortError without wrapping", async () => {
			const abortError = Object.assign(new Error("Aborted"), {
				name: "AbortError"
			});
			vi.stubGlobal("fetch", vi.fn().mockRejectedValue(abortError));
			const req = new Request("https://example.com/api");
			await expect(safeFetch(req)).rejects.toThrow("Aborted");
			await expect(safeFetch(req)).rejects.not.toThrow(OfflineError);
		});

		it("should send with XMLHttpRequest to report the progress", async () => {
			MockXHR.instances = [];
			vi.stubGlobal("XMLHttpRequest", MockXHR);
			vi.stubGlobal("fetch", vi.fn());

			const req = new Request("https://example.com/api", { method: "POST" });
			const promise = safeFetch(req, () => {});
			await flush();

			MockXHR.instances[0].emitLoad("{}");

			await expect(promise).resolves.toBeInstanceOf(Response);
			expect(fetch).not.toHaveBeenCalled();
		});
	});
});
