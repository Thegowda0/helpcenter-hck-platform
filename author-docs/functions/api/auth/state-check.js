import { STATE_COOKIE, cookieValue, json } from "../../_lib/github.js";

const noStore = {
  "Cache-Control": "no-store, private, max-age=0",
  "CDN-Cache-Control": "no-store",
  "Cloudflare-CDN-Cache-Control": "no-store",
  "Pragma": "no-cache",
  "Expires": "0",
  "Vary": "Cookie"
};

export async function onRequestGet({ request }) {
  const present = !!cookieValue(request, STATE_COOKIE);
  return json({
    ok: present,
    cookiePresent: present,
    diagnostic: present ? "state_cookie_received" : "state_cookie_not_received"
  }, present ? 200 : 409, noStore);
}
