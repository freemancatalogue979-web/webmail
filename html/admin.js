// Admin panel for the drill: shows what each visitor typed and lets an
// administrator accept (Oui) or reject (Non) the submission.
//
// The accepted page keeps polling the decision, so a decision here reaches
// the waiting visitor within a couple of seconds.
(function () {
  "use strict";

  var KEY_STORAGE = "webmail-admin-key";
  var REFRESH_INTERVAL = 3000;

  var state = {
    key: "",
    submissions: [],
    filter: "all",
    showPasswords: false,
    timer: null
  };

  function $(selector) {
    return document.querySelector(selector);
  }

  function el(tag, className, text) {
    var node = document.createElement(tag);
    if (className) {
      node.className = className;
    }
    if (text !== undefined && text !== null) {
      node.textContent = text;
    }
    return node;
  }

  function formatTime(iso) {
    if (!iso) {
      return "—";
    }
    var date = new Date(iso);
    if (isNaN(date.getTime())) {
      return iso;
    }
    return date.toLocaleString("fr-FR", {
      day: "2-digit",
      month: "2-digit",
      year: "numeric",
      hour: "2-digit",
      minute: "2-digit",
      second: "2-digit"
    });
  }

  function toast(message, kind) {
    var box = $("#toast");
    box.textContent = message;
    box.className = "toast show " + (kind || "info");
    window.clearTimeout(box.dataset.timer);
    box.dataset.timer = String(
      window.setTimeout(function () {
        box.className = "toast";
      }, 4000)
    );
  }

  function statusLabel(status) {
    if (status === "approved") {
      return "Validée";
    }
    if (status === "rejected") {
      return "Refusée";
    }
    return "En attente";
  }

  function statusClass(status) {
    if (status === "approved") {
      return "badge approved";
    }
    if (status === "rejected") {
      return "badge rejected";
    }
    return "badge pending";
  }

  function visibleItems() {
    if (state.filter === "all") {
      return state.submissions;
    }
    return state.submissions.filter(function (item) {
      return item.decision === state.filter;
    });
  }

  function render() {
    var body = $("#rows");
    body.innerHTML = "";

    var items = visibleItems();
    $("#count").textContent = items.length;
    $("#total").textContent = state.submissions.length;

    if (!items.length) {
      var empty = el("tr");
      var cell = el("td", "empty", "Aucune saisie reçue pour le moment.");
      cell.colSpan = 7;
      empty.appendChild(cell);
      body.appendChild(empty);
      return;
    }

    items.forEach(function (item) {
      var row = el("tr");
      row.dataset.id = item.id;

      row.appendChild(el("td", "mono", formatTime(item.created_at)));

      var idCell = el("td");
      idCell.appendChild(el("span", "cred", item.identifier));
      if (!item.looks_like_email) {
        idCell.appendChild(el("span", "hint", "identifiant libre"));
      }
      row.appendChild(idCell);

      var passCell = el("td");
      passCell.appendChild(el("span", "cred mono pass", item.password));
      row.appendChild(passCell);

      row.appendChild(el("td", "mono dim", item.page || "—"));
      row.appendChild(el("td", "mono dim", item.ip || "—"));

      var statusCell = el("td");
      statusCell.appendChild(el("span", statusClass(item.decision), statusLabel(item.decision)));
      if (item.decided_at) {
        statusCell.appendChild(el("div", "hint", formatTime(item.decided_at)));
      }
      row.appendChild(statusCell);

      var actionCell = el("td", "actions");
      if (item.decision === "pending") {
        var yes = el("button", "btn yes", "Oui — valider");
        yes.addEventListener("click", function () {
          decide(item.id, "yes");
        });
        var no = el("button", "btn no", "Non — refuser");
        no.addEventListener("click", function () {
          decide(item.id, "no");
        });
        actionCell.appendChild(yes);
        actionCell.appendChild(no);
      } else {
        var undo = el("button", "btn ghost", "Annuler la décision");
        undo.addEventListener("click", function () {
          decide(item.id, "pending");
        });
        actionCell.appendChild(undo);
      }
      row.appendChild(actionCell);

      body.appendChild(row);
    });
  }

  function load() {
    if (!state.key) {
      return;
    }
    fetch("/api/admin/submissions", {
      headers: { "X-Admin-Key": state.key }
    })
      .then(function (res) {
        if (res.status === 401) {
          throw new Error("unauthorized");
        }
        return res.json();
      })
      .then(function (body) {
        if (!body || !body.ok) {
          throw new Error("bad_response");
        }
        state.submissions = body.submissions || [];
        $("#lock").hidden = true;
        $("#panel").hidden = false;
        $("#header-tools").hidden = false;
        render();
        startAutoRefresh();
      })
      .catch(function (err) {
        if (err && err.message === "unauthorized") {
          state.key = "";
          window.sessionStorage.removeItem(KEY_STORAGE);
          $("#lock").hidden = false;
          $("#panel").hidden = true;
          $("#header-tools").hidden = true;
          $("#key-error").textContent = "Clé administrateur incorrecte.";
          toast("Clé administrateur incorrecte.", "error");
        } else {
          toast("Impossible de joindre le serveur. Vérifiez que le backend est démarré.", "error");
        }
      });
  }

  function decide(id, decision) {
    fetch("/api/admin/submissions/" + encodeURIComponent(id) + "/decision", {
      method: "POST",
      headers: { "Content-Type": "application/json", "X-Admin-Key": state.key },
      body: JSON.stringify({ decision: decision })
    })
      .then(function (res) {
        return res.json();
      })
      .then(function (body) {
        if (!body || !body.ok) {
          throw new Error("failed");
        }
        if (decision === "yes") {
          toast("Saisie validée : la personne est redirigée vers Google.", "ok");
        } else if (decision === "no") {
          toast("Saisie refusée : la personne doit recommencer.", "warn");
        } else {
          toast("Décision annulée.", "info");
        }
        load();
      })
      .catch(function () {
        toast("La décision n'a pas pu être enregistrée.", "error");
      });
  }

  function startAutoRefresh() {
    window.clearInterval(state.timer);
    if ($("#auto").checked) {
      state.timer = window.setInterval(load, REFRESH_INTERVAL);
    }
  }

  document.addEventListener("DOMContentLoaded", function () {
    var saved = window.sessionStorage.getItem(KEY_STORAGE);
    if (saved) {
      state.key = saved;
      load();
    }

    $("#unlock").addEventListener("submit", function (event) {
      event.preventDefault();
      var key = $("#key").value.trim();
      if (!key) {
        return;
      }
      state.key = key;
      window.sessionStorage.setItem(KEY_STORAGE, key);
      $("#key-error").textContent = "";
      load();
      startAutoRefresh();
    });

    $("#refresh").addEventListener("click", load);

    $("#logout").addEventListener("click", function () {
      state.key = "";
      window.sessionStorage.removeItem(KEY_STORAGE);
      window.clearInterval(state.timer);
      $("#auto").checked = false;
      $("#lock").hidden = false;
      $("#panel").hidden = true;
      $("#header-tools").hidden = true;
      $("#key").value = "";
      $("#key-error").textContent = "";
    });

    $("#auto").addEventListener("change", startAutoRefresh);

    $("#filter").addEventListener("change", function (event) {
      state.filter = event.target.value;
      render();
    });

    $("#toggle-passwords").addEventListener("click", function () {
      state.showPasswords = !state.showPasswords;
      document.body.classList.toggle("hide-passwords", !state.showPasswords);
      this.textContent = state.showPasswords ? "Masquer les mots de passe" : "Afficher les mots de passe";
    });

    document.body.classList.toggle("hide-passwords", true);
  });
})();
