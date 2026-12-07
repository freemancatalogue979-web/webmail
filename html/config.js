// Endpoints of the drill API.
//
// The FastAPI backend serves them as-is. On PHP hosting (cPanel) the copy in
// the cpanel/ folder replaces this file with the .php addresses -- the pages
// themselves never change.
window.DRILL_API = {
  login: "/api/login",
  status: "/api/submission/{id}",
  list: "/api/admin/submissions",
  decision: "/api/admin/submissions/{id}/decision",
  telegram: "/api/admin/telegram",
  telegramTest: "/api/admin/telegram/test"
};
