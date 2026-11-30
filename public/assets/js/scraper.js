const pagesInput = document.getElementById("pages");
const scrapeAllCheckbox = document.getElementById("scrape_all");
const expectedBooks = document.getElementById("expectedBooks");

const scrapeForm = document.getElementById("scrapeForm");
const startButton = document.getElementById("startButton");

const progressSection = document.getElementById("progressSection");
const progressText = document.getElementById("progressText");
const progressBar = document.getElementById("progressBar");
const progressStatus = document.getElementById("progressStatus");

const scrapingReport = document.getElementById("scrapingReport");

const reportExpected = document.getElementById("reportExpected");
const reportPages = document.getElementById("reportPages");
const reportSuccessful = document.getElementById("reportSuccessful");
const reportFailed = document.getElementById("reportFailed");

const reportInserted = document.getElementById("reportInserted");
const reportUpdated = document.getElementById("reportUpdated");
const reportUnchanged = document.getElementById("reportUnchanged");
const reportSaveFailed = document.getElementById("reportSaveFailed");

const reportErrors = document.getElementById("reportErrors");

const stopButton = document.getElementById("stopButton");

const pageMode = document.getElementById("pageMode");
const categoryMode = document.getElementById("categoryMode");

const categoryInput = document.getElementById("category");

let scrapingMode = "pages";

let pollingInterval = null;
let currentRunId = null;

let allBooksExpected = null;
let allBooksPromise = null;

function setScrapingMode(mode, refreshExpected = true) {
  if (startButton.disabled) return;

  scrapingMode = mode;

  const isPageMode = mode === "pages";

  pagesInput.disabled = !isPageMode || scrapeAllCheckbox.checked;
  scrapeAllCheckbox.disabled = !isPageMode;

  categoryInput.disabled = isPageMode;

  pagesInput.required = isPageMode && !scrapeAllCheckbox.checked;
  categoryInput.required = !isPageMode;

  pageMode.classList.toggle("border-primary", isPageMode);
  categoryMode.classList.toggle("border-primary", !isPageMode);

  pageMode.classList.toggle("border-2", isPageMode);
  categoryMode.classList.toggle("border-2", !isPageMode);

  if (refreshExpected) updateExpected();
}

pageMode.addEventListener("click", () => setScrapingMode("pages"));

categoryMode.addEventListener("click", () => setScrapingMode("category"));

// Default selection
setScrapingMode("pages");

// Start scraping
scrapeForm.addEventListener("submit", async function (event) {
  event.preventDefault();
  if (scrapingMode === "pages" && scrapeAllCheckbox.checked) {
    if (allBooksExpected === null) {
      startButton.disabled = true;
      startButton.textContent = "Calculating expected books...";

      try {
        await updateExpected();

        if (allBooksExpected === null) {
          throw new Error("Unable to calculate expected books.");
        }
      } catch (error) {
        alert(error.message);
        startButton.disabled = false;
        startButton.textContent = "Start Scraping";
        return;
      }
    }
  }

  const formData = new FormData(scrapeForm);

  formData.set("mode", scrapingMode);

  if (scrapingMode === "pages" && scrapeAllCheckbox.checked) {
    formData.set("total_books_expected", allBooksExpected);
  }

  currentRunId = Date.now() + "-" + Math.random().toString(36).slice(2);
  formData.set("run_id", currentRunId);

  startButton.disabled = true;
  startButton.textContent = "Scraping...";

  stopButton.disabled = false;
  stopButton.innerHTML = '<i class="bi bi-stop-circle"></i> Stop Scraping';

  progressSection.classList.remove("d-none");
  scrapingReport.classList.add("d-none");

  progressBar.style.width = "0%";
  progressBar.textContent = "0%";
  progressBar.classList.add("progress-bar-animated");

  progressText.textContent = "Starting scraper...";
  progressStatus.textContent = "Scraping in progress...";

  // Start polling
  startPolling();

  //Start scraping
  fetch("scrape.php", {
    method: "POST",
    body: formData,
  })
    .then(async (response) => {
      if (!response.ok) {
        throw new Error("Failed to start scraping");
      }

      const result = await response.json();

      if (!result.success) {
        throw new Error(result.message || "Scraping failed");
      }
      await getProgress();
    })

    .catch((error) => {
      clearInterval(pollingInterval);

      progressStatus.textContent = "Error";
      progressText.textContent = error.message;

      startButton.disabled = false;
      startButton.textContent = "Start Scraping";

      stopButton.disabled = true;
      stopButton.textContent = "Stop Scraping";
    });
});

stopButton.addEventListener("click", async function () {
  const confirmed = confirm("Are you sure you want to stop scraping?");

  if (!confirmed) return;

  stopButton.disabled = true;
  stopButton.innerHTML = "Stopping...";

  try {
    const response = await fetch("stop-scraping.php", {
      method: "POST",
    });

    const result = await response.json();

    if (!response.ok || !result.success) {
      throw new Error(result.message || "Unable to stop scraping");
    }

    progressStatus.textContent = " Stop requested";
    progressText.textContent = "Waiting for scraper to stop...";
  } catch (error) {
    alert(error.message);

    stopButton.disabled = false;
    stopButton.innerHTML = '<i class="bi bi-stop-circle"></i> Stop Scraping';
  }
});

// Start progress polling
function startPolling() {
  if (pollingInterval !== null) {
    clearInterval(pollingInterval);
  }

  pollingInterval = setInterval(getProgress, 1000);
}

// Get scraping progress

async function getProgress() {
  try {
    const response = await fetch("scrape.php", {
      method: "GET",
      cache: "no-store",
    });

    if (!response.ok) {
      throw new Error("Unable to fetch scraping progress");
    }

    const data = await response.json();

    // Handle active scraping
    if (data.status === "running") {
      if (currentRunId === null) {
        currentRunId = data.runId;
        restoreSettings(data);
      } else if (data.runId !== currentRunId) {
        return;
      }

      progressSection.classList.remove("d-none");
      scrapingReport.classList.add("d-none");

      startButton.disabled = true;
      startButton.textContent = "Scraping...";

      stopButton.disabled = false;
      stopButton.innerHTML =
        '<i class="bi bi-stop-circle"></i> Stop Scraping';

      progressStatus.textContent = "Scraping in progress...";
      progressBar.classList.add("progress-bar-animated");

      const total = data.totalBooksExpected || 0;
      const processed = data.totalProcessed || 0;

      const percentage =
        total > 0
          ? Math.min(Math.round((processed / total) * 100), 100)
          : 0;

      progressBar.style.width = percentage + "%";
      progressBar.textContent = percentage + "%";

      progressText.textContent =
        `${processed} books processed | Successful: ${data.successful || 0} | Failed: ${data.failed || 0}`;

      return;
    }

    // Handle completed, stopped, or failed scraping
    const terminalStatuses = ["completed", "stopped", "error"];

    const isCurrentRun =
      currentRunId !== null &&
      data.runId === currentRunId &&
      terminalStatuses.includes(data.status);


    // Do not display an old report when dashboard is reopened
if (currentRunId === null) {
    clearInterval(pollingInterval);

    progressSection.classList.add("d-none");
    scrapingReport.classList.add("d-none");

    startButton.disabled = false;
    startButton.textContent = "Start Scraping";

    stopButton.disabled = true;
    stopButton.textContent = "Stop Scraping";

    return;
}

if (data.runId !== currentRunId) {
    return;
}

if (!terminalStatuses.includes(data.status)) {
    return;
}

clearInterval(pollingInterval);

    // Display the final report for the current run
    progressSection.classList.remove("d-none");
    scrapingReport.classList.remove("d-none");

    if (data.status === "completed") { 

      updateBookCount();
      progressStatus.textContent = "Scraping completed";
      progressText.textContent = "Scraping completed successfully.";
    } else if (data.status === "stopped") {
      progressStatus.textContent = "Scraping stopped";
      progressText.textContent = "Scraping stopped by user.";
    } else if (data.status === "error") {
      progressStatus.textContent = "Scraping failed";
      progressText.textContent =
        data.scrapeError || "An error occurred during scraping.";
    }

    displayReport(data);

    progressBar.classList.remove("progress-bar-animated");

    const total = data.totalBooksExpected || 0;
    const processed = data.totalProcessed || 0;

    const percentage =
      total > 0
        ? Math.min(Math.round((processed / total) * 100), 100)
        : 0;

    progressBar.style.width = percentage + "%";
    progressBar.textContent = percentage + "%";

    startButton.disabled = false;
    startButton.textContent = "Start Scraping";










    
    stopButton.disabled = true;
    stopButton.textContent = "Stop Scraping";


  } catch (error) {
    console.error("Progress error:", error);
  }
}


// Display scraping report
function displayReport(data) {
  scrapingReport.classList.remove("d-none");

  reportExpected.textContent = data.totalBooksExpected ?? 0;
  reportPages.textContent = data.pagesProcessed ?? 0;
  reportSuccessful.textContent = data.successful ?? 0;
  reportFailed.textContent = data.failed ?? 0;

  reportInserted.textContent = data.inserted ?? 0;
  reportUpdated.textContent = data.updated ?? 0;
  reportUnchanged.textContent = data.unchanged ?? 0;
  reportSaveFailed.textContent = data.saveFailed ?? 0;

  reportErrors.innerHTML = "";

  if (data.errors && data.errors.length > 0) {
    data.errors.forEach((error) => {
      const errorItem = document.createElement("p");

      errorItem.textContent = `${error.title}: ${error.message}`;

      reportErrors.appendChild(errorItem);
    });
  } else {
    reportErrors.textContent = "No errors.";
  }
}

async function updateExpected() {
  if (scrapingMode === "pages") {
    if (scrapeAllCheckbox.checked) {
      if (allBooksExpected !== null) {
        expectedBooks.textContent = allBooksExpected;
        return;
      }

      expectedBooks.textContent = "Calculating...";

      try {
        if (!allBooksPromise) {
          const url = new URL(window.location.href);

          url.searchParams.set("action", "expected_all_books");

          allBooksPromise = fetch(url)
            .then(async (response) => {
              const data = await response.json();

              if (!response.ok || !data.success) {
                throw new Error(data.message || "Count retrieval failed");
              }

              return data.expectedBooks;
            })
            .finally(() => {
              allBooksPromise = null;
            });
        }

        const count = await allBooksPromise;

        allBooksExpected = count;

        // Prevent updating the display if the selection changed
        if (scrapingMode === "pages" && scrapeAllCheckbox.checked) {
          expectedBooks.textContent = count;
        }
      } catch (error) {
        if (scrapingMode === "pages" && scrapeAllCheckbox.checked) {
          expectedBooks.textContent = "Error";
        }

        console.error(error);
      }

      return;
    }

    const pages = parseInt(pagesInput.value) || 0;
    expectedBooks.textContent = pages * 20;
  } else if (scrapingMode === "category") {
    const categoryId = categoryInput.value;

    if (!categoryId) {
      expectedBooks.textContent = "Select a category";
      return;
    }
    expectedBooks.textContent = "Calculating...";

    try {
      const url = new URL(window.location.href);

      url.searchParams.set("action", "expected_books");
      url.searchParams.set("category_id", categoryId);

      const response = await fetch(url);
      const result = await response.text();
      const data = JSON.parse(result);

      if (categoryInput.value !== categoryId) {
        return;
      }

      if (!response.ok || !data.success) {
        throw new Error(data.message || "Count retrieval failed");
      }

      expectedBooks.textContent = data.expectedBooks;
    } catch (error) {
      if (categoryInput.value === categoryId) {
        expectedBooks.textContent = "Error";
      }
    }
  }
}

// Calculate expected books
pagesInput.addEventListener("input", updateExpected);
categoryInput.addEventListener("change", updateExpected);
getProgress(); 

// Disable page input when scraping all pages
scrapeAllCheckbox.addEventListener("change", function () {
  pagesInput.disabled = this.checked;
  pagesInput.required = !this.checked;

  updateExpected();
});

// Restore scraping state after page refresh
async function restoreActiveScrape() {
  await getProgress();

  // Resume polling if an active scrape was found
  if (currentRunId !== null) {
    startPolling();
  }
}

restoreActiveScrape();

function restoreSettings(data) {
  if (data.mode === "pages") {
    pagesInput.value = data.pages ?? 5;
    scrapeAllCheckbox.checked = data.scrapeAll === true;
  }

  if (data.mode === "category" && data.categoryId != null) {
    categoryInput.value = String(data.categoryId);
  }

  setScrapingMode(data.mode || "pages", false);
  expectedBooks.textContent = data.totalBooksExpected ?? 0;
}


async function updateBookCount() {
    try {
        const response = await fetch("scrape.php?action=book-count", {
            method: "GET",
            cache: "no-store"
        });

        if (!response.ok) {
            throw new Error(`HTTP error: ${response.status}`);
        }

        const data = await response.json();

        const bookCountElement = document.getElementById("total-books");

        if (bookCountElement) {
            bookCountElement.textContent = data.count;
        }

    } catch (error) {
        console.error("Failed to update book count:", error);
    }
}