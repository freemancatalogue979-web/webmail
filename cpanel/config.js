// Endpoints of the drill API -- PHP hosting.
//
// This file replaces html/config.js when the pages are uploaded to a cPanel
// (or any other PHP) host: the same pages and the same admin.js talk to the
// PHP endpoints instead of the FastAPI ones.
window.DRILL_API = {
  login: "api/login.php",
  status: "api/submission.php?id={id}",
  list: "api/admin/list.php",
  decision: "api/admin/decision.php?id={id}",
  telegram: "api/admin/telegram.php",
  telegramTest: "api/admin/telegram_test.php"
};
