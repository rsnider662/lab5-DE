const direction = document.getElementById("direction");
const amount = document.getElementById("amount");
const level = document.getElementById("level");
const total = document.getElementById("total");

function calc() {
  total.textContent = direction.value * amount.value * level.value;
}

direction.addEventListener("change", calc);
amount.addEventListener("change", calc);
level.addEventListener("change", calc);
calc();
