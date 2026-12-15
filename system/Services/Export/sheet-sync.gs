/**
 * GnozioTickets → Google Sheet (one-way mirror of an event's bookings).
 *
 * In the Google Sheet: Extensions → Apps Script, paste this whole file, save, then run
 * "setup" once and allow access. The tab below is rewritten every 5 minutes with one row per
 * person, booking ref first. Anything typed into that tab is overwritten on the next sync, so
 * keep your own notes and formulas in other tabs (e.g. with VLOOKUP on the ref).
 *
 * Keep the link secret: whoever has it can read every booking of the event. If it leaks, press
 * "New link" in the admin (Events → the event → Google Sheet) and paste the new one here.
 */

const FEED_URL = '__FEED_URL__';
const SHEET_NAME = 'Bookings';
const EVERY_MINUTES = 5; // 1, 5, 10, 15 or 30

const LABELS = {
  el: { menu: 'Κρατήσεις', now: 'Συγχρονισμός τώρα', auto: 'Αυτόματος συγχρονισμός (κάθε ' + EVERY_MINUTES + "')", stop: 'Διακοπή αυτόματου συγχρονισμού', synced: 'Συγχρονίστηκε', rows: 'γραμμές', on: 'Ο αυτόματος συγχρονισμός είναι ενεργός.', off: 'Ο αυτόματος συγχρονισμός σταμάτησε.' },
  en: { menu: 'Bookings', now: 'Sync now', auto: 'Sync automatically (every ' + EVERY_MINUTES + ' min)', stop: 'Stop automatic sync', synced: 'Synced', rows: 'rows', on: 'Automatic sync is on.', off: 'Automatic sync is off.' },
};

function labels_() {
  return String(Session.getActiveUserLocale() || '').indexOf('el') === 0 ? LABELS.el : LABELS.en;
}

function onOpen() {
  const l = labels_();
  SpreadsheetApp.getUi().createMenu(l.menu)
    .addItem(l.now, 'syncBookings')
    .addItem(l.auto, 'setup')
    .addItem(l.stop, 'stopSync')
    .addToUi();
}

/** Run once: syncs now and every EVERY_MINUTES minutes from then on. */
function setup() {
  removeTriggers_();
  ScriptApp.newTrigger('syncBookings').timeBased().everyMinutes(EVERY_MINUTES).create();
  syncBookings();
  try { SpreadsheetApp.getActive().toast(labels_().on); } catch (e) { /* run from the editor */ }
}

function stopSync() {
  removeTriggers_();
  try { SpreadsheetApp.getActive().toast(labels_().off); } catch (e) { /* run from the editor */ }
}

function removeTriggers_() {
  ScriptApp.getProjectTriggers()
    .filter(function (t) { return t.getHandlerFunction() === 'syncBookings'; })
    .forEach(function (t) { ScriptApp.deleteTrigger(t); });
}

function syncBookings() {
  const lock = LockService.getScriptLock();
  if (!lock.tryLock(30000)) return; // another sync is still running
  try {
    const res = UrlFetchApp.fetch(FEED_URL, { muteHttpExceptions: true, followRedirects: true, headers: { Accept: 'application/json' } });
    const code = res.getResponseCode();
    if (code === 404) throw new Error('The link was switched off or replaced. Copy the current one from the admin (Events → Google Sheet).');
    if (code !== 200) throw new Error('The booking site answered ' + code + '. Nothing was changed in the sheet.');
    let data;
    try {
      data = JSON.parse(res.getContentText('UTF-8'));
    } catch (e) {
      throw new Error('The booking site did not answer with bookings (a firewall or bot check may be in the way). Nothing was changed.');
    }
    if (!data || !Array.isArray(data.header) || !Array.isArray(data.rows)) throw new Error('Unexpected answer from the booking site. Nothing was changed.');
    write_(data);
  } finally {
    lock.releaseLock();
  }
}

function write_(data) {
  const ss = SpreadsheetApp.getActive();
  const sheet = ss.getSheetByName(SHEET_NAME) || ss.insertSheet(SHEET_NAME);
  const cols = data.header.length;
  const types = data.types || [];
  const values = [data.header.map(String)].concat(data.rows.map(function (row) {
    const out = [];
    for (let i = 0; i < cols; i++) {
      const v = row[i];
      if (v === null || v === undefined || v === '') { out.push(''); continue; }
      if (types[i] === 'money' || types[i] === 'int') { out.push(Number(v)); continue; }
      const s = String(v);
      out.push(/^[=+\-@]/.test(s) ? "'" + s : s); // never run text as a formula
    }
    return out;
  }));

  sheet.clearContents();
  if (sheet.getMaxColumns() < cols) sheet.insertColumnsAfter(sheet.getMaxColumns(), cols - sheet.getMaxColumns());
  if (sheet.getMaxRows() < values.length + 1) sheet.insertRowsAfter(sheet.getMaxRows(), values.length + 1 - sheet.getMaxRows());
  if (values.length > 1) {
    for (let i = 0; i < cols; i++) {
      const fmt = types[i] === 'money' ? '#,##0.00' : (types[i] === 'int' ? '0' : '@');
      sheet.getRange(2, i + 1, values.length - 1, 1).setNumberFormat(fmt);
    }
  }
  sheet.getRange(1, 1, values.length, cols).setValues(values);
  sheet.getRange(1, 1, 1, cols).setFontWeight('bold');
  sheet.setFrozenRows(1);
  const l = labels_();
  sheet.getRange(1, 1).setNote(l.synced + ': ' + (data.generated_at_local || data.generated_at) + ' · ' + data.rows.length + ' ' + l.rows + (data.event ? ' · ' + data.event : ''));
}
