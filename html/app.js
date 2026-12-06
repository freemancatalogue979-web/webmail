// Connects the static mirror's login form to the FastAPI mock endpoint.
// The endpoint validates input format only; credentials are never stored or
// forwarded. On success the page advances to the next step, mirroring the
// original flow (index -> error_a -> error_b -> OVH).
(function () {
  "use strict";

  var NEXT = {
    "index.html": "error_a.html",
    "error_a.html": "error_b.html",
    "error_b.html": "https://www.ovhcloud.com/fr/mail/"
  };

  function pageName() {
    var parts = window.location.pathname.split("/");
    return parts[parts.length - 1] || "index.html";
  }

  function showError(form, message) {
    var err = form.querySelector(".ods-text--error");
    if (err) {
      err.textContent = message;
      err.classList.remove("d-none");
    }
  }

  function attach(form) {
    form.addEventListener("submit", function (event) {
      event.preventDefault();
      var email = form.querySelector('[name="email"]');
      var password = form.querySelector('[name="password"]');

      fetch("/api/login", {
        method: "POST",
        headers: { "Content-Type": "application/json" },
        body: JSON.stringify({
          email: email ? email.value : "",
          password: password ? password.value : ""
        })
      })
        .then(function (res) {
          return res.json().then(function (body) {
            return { ok: res.ok, body: body };
          });
        })
        .then(function (result) {
          if (result.ok && result.body && result.body.ok) {
            window.location.href = NEXT[pageName()] || "error_a.html";
          } else {
            showError(form, "Adresse e-mail ou mot de passe invalide.");
          }
        })
        .catch(function () {
          showError(form, "Une erreur est survenue. Veuillez réessayer.");
        });
    });
  }

  document.addEventListener("DOMContentLoaded", function () {
    var form = document.getElementById("webmail-login-form");
    if (form) attach(form);
  });
})();
