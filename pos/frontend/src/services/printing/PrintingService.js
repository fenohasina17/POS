/**
 * PrintingService - Gestion des impressions et PDF (VERSION SANS LOCALSTORAGE)
 */
import { brand } from '@/services/branding'

// Champs propres au modèle de ticket client (voir receiptTemplate.js)
const receiptFields = (d) => ({
  title: d.title || brand.value.ticketTitle, // addition et duplicata n'en donnent pas
  logoSrc: d.logoSrc,
  ticketNumber: d.ticketNumber ?? d.number,
  posCode: d.posCode,
  cashierName: d.cashierName,
  serverName: d.serverName,
  cashRegisterName: d.cashRegisterName,
  serviceLabel: d.serviceLabel,
  amountReceived: d.amountReceived ?? null,
  changeAmount: d.changeAmount ?? null,
  beeper: d.beeper ?? null
})

class PrintingService {
  constructor() {
    this.detectEnvironment();
  }

  detectEnvironment() {
    const isElectron = !!(window && window.electronAPI);
    this.isElectron = isElectron;
    console.log(`[DEBUG_PRINT] Environnement détecté : ${isElectron ? 'Electron' : 'Navigateur classique (Web)'}`);
  }

  /**
   * 1. LA FACTURE CLIENT : Envoi à la caisse principale ('receipt' par défaut)
   */
  async printInvoicePDF(invoiceData) {
    if (!this.isElectron || !window.electronAPI) {
      console.error('[DEBUG_PRINT] Electron API indisponible pour printInvoicePDF');
      return { success: false, message: 'Electron API not available' };
    }

    try {
      const subtotal = invoiceData.subtotal || invoiceData.items.reduce((sum, item) => sum + (item.price * item.quantity), 0);
      const total = invoiceData.total || subtotal - (invoiceData.discount || 0);

      const printData = {
        printerName: 'receipt', // Caisse par défaut
        companyName: invoiceData.companyName || brand.value.name.toUpperCase(),
        address: invoiceData.address || 'Antananarivo, Madagascar',
        phone: invoiceData.phone || '034 00 000 00',
        number: invoiceData.number || `FACT-${Date.now()}`,
        date: invoiceData.date || new Date().toLocaleString('fr-FR'),
        items: invoiceData.items.map(item => ({
          name: item.name,
          quantity: Number(item.quantity) || 1,
          price: Number(item.price) || 0,
          total: (Number(item.quantity) || 1) * (Number(item.price) || 0),
          serviceType: item.serviceType || null
        })),
        subtotal: subtotal,
        discount: invoiceData.discount || 0,
        total: total,
        client: invoiceData.client || '',
        payments: invoiceData.payments || [{ method: 'Espèces', amount: total }],
        ...receiptFields(invoiceData)
      };

      console.log(`[DEBUG_PRINT] Envoi de la facture finale à la caisse (receipt)`);
      return await window.electronAPI.printPDFReceipt(printData);
    } catch (err) {
      console.error('[DEBUG_PRINT] Erreur impression PDF Facture :', err);
      return { success: false, message: err.message };
    }
  }

  /**
   * 2. LES BONS DE PREPARATION (PDF) : Reçoit l'imprimante cible directe depuis InvoiceModal
   */
  async printOrderPDF(tableInfo, items, printerName = 'receipt') {
    if (!this.isElectron || !window.electronAPI) {
      return { success: false, message: 'Electron API not available' };
    }
    try {
      // Si printerName est absent ou invalide, on se replie sur l'imprimante générale 'receipt'
      const finalPrinter = printerName || 'receipt';
      console.log(`[DEBUG_PRINT] Transmission du bon de cuisine à Electron vers : "${finalPrinter}"`);

      return await window.electronAPI.printPDFOrder({
        printerName: finalPrinter,
        savePDF: false,
        tableInfo: { name: tableInfo.name, ticketNumber: tableInfo.ticketNumber, serviceType: tableInfo.serviceType || null, stations: tableInfo.stations || [] },
        items: items.map(item => ({ name: item.name, quantity: item.quantity, price: item.price, serviceType: item.serviceType || item.service_type || null }))
      });
    } catch (err) {
      console.error('[DEBUG_PRINT] Erreur dans printOrderPDF :', err);
      return { success: false, message: err.message };
    }
  }

  /**
   * Impression classique/brute du reçu caisse
   */
  async printInvoice(invoiceData) {
    if (!this.isElectron || !window.electronAPI) {
      return { success: false, message: 'Electron API not available' };
    }
    try {
      const printData = {
        companyName: invoiceData.companyName || brand.value.name.toUpperCase(),
        address: invoiceData.address || 'Antananarivo, Madagascar',
        phone: invoiceData.phone || '034 00 000 00',
        number: invoiceData.number || `FACT-${Date.now()}`,
        date: invoiceData.date || new Date().toLocaleString('fr-FR'),
        items: invoiceData.items.map(item => ({ name: item.name, quantity: item.quantity, price: item.price, total: item.price * item.quantity, serviceType: item.serviceType || null })),
        subtotal: invoiceData.subtotal || invoiceData.items.reduce((sum, item) => sum + (item.price * item.quantity), 0),
        discount: invoiceData.discount || 0,
        total: invoiceData.total || invoiceData.items.reduce((sum, item) => sum + (item.price * item.quantity), 0),
        client: invoiceData.client || '',
        payments: invoiceData.payments || [{ method: 'Espèces', amount: invoiceData.total || 0 }],
        printerName: 'receipt',
        ...receiptFields(invoiceData)
      };

      return await window.electronAPI.printReceipt(printData);
    } catch (err) {
      return { success: false, message: err.message };
    }
  }

  /**
   * Tri et impression brute des bons de cuisine (sans PDF)
   */
  async printOrder(tableInfo, items) {
    if (!this.isElectron || !window.electronAPI) {
      return [{ success: false, message: 'Electron API not available' }];
    }

    const printerGroups = {};

    items.forEach((item) => {
      const printerName = item.printer?.name || item.printer || 'receipt';
      if (!printerGroups[printerName]) {
        printerGroups[printerName] = [];
      }
      printerGroups[printerName].push({
        name: item.name,
        quantity: item.quantity,
        price: item.price,
        serviceType: item.serviceType || item.service_type || null
      });
    });

    const printPromises = Object.entries(printerGroups).map(async ([printerName, groupItems]) => {
      try {
        return await window.electronAPI.printOrder({
          printerName: printerName,
          // Tous les postes de ce ticket : chaque bon cite les autres (« suite de commande »)
          tableInfo: { name: tableInfo.name, ticketNumber: tableInfo.ticketNumber, serviceType: tableInfo.serviceType || null, stations: Object.keys(printerGroups) },
          items: groupItems
        });
      } catch (err) {
        return { success: false, message: err.message };
      }
    });

    return Promise.all(printPromises);
  }

  async generateAndPrintInvoicePDF(invoiceData, savePDF = false) {
    if (!this.isElectron || !window.electronAPI) {
      return { success: false, message: 'Electron API not available', path: null };
    }
    try {
      const subtotal = invoiceData.subtotal || invoiceData.items.reduce((sum, item) => sum + (item.price * item.quantity), 0);
      const total = invoiceData.total || subtotal - (invoiceData.discount || 0);

      const printData = {
        printerName: 'receipt',
        savePDF: savePDF,
        companyName: invoiceData.companyName || brand.value.name.toUpperCase(),
        address: invoiceData.address || 'Antananarivo, Madagascar',
        phone: invoiceData.phone || '034 00 000 00',
        number: invoiceData.number || `FACT-${Date.now()}`,
        date: invoiceData.date || new Date().toLocaleString('fr-FR'),
        items: invoiceData.items.map(item => ({
          name: item.name,
          quantity: Number(item.quantity) || 1,
          price: Number(item.price) || 0,
          total: (Number(item.quantity) || 1) * (Number(item.price) || 0),
          serviceType: item.serviceType || null
        })),
        subtotal: subtotal,
        discount: invoiceData.discount || 0,
        total: total,
        client: invoiceData.client || '',
        payments: invoiceData.payments || [{ method: 'Espèces', amount: total }],
        ...receiptFields(invoiceData)
      };

      return await window.electronAPI.generateAndPrintPDFReceipt(printData);
    } catch (err) {
      console.error('[DEBUG_PRINT] Erreur génération/impression Reçu PDF:', err);
      return { success: false, message: err.message, path: null };
    }
  }

 async printSessionSummary(summaryData) {
    const isElectron = !!(window && window.electronAPI);
    if (!isElectron) {
      return { success: false, message: 'Electron API not available' };
    }

    try {
      console.log(`[DEBUG_PRINT] Préparation du résumé complet`);

      const session = summaryData.session || {};

      // On prépare les données
      const printData = {
        cash_register_name: session.cash_register?.name || 'Caisse Principale',
        user_name: session.user?.name || 'Inconnu',
        opened_at: session.opened_at,
        closed_at: session.closed_at || 'En cours',
        starting_amount: Number(session.starting_amount) || 0,
        actual_cash_amount: Number(session.actual_cash_amount) || 0,
        total_sales: Number(summaryData.total_sales) || 0,
        categories: summaryData.categories || [],
        payments: summaryData.payments || [],
        company_name: brand.value.footerName
      };

      // 🔴 LA CORRECTION EST ICI 🔴
      // On détruit les Proxies de Vue.js pour créer un objet pur (Plain Object) compatible avec Electron
      const safePrintData = JSON.parse(JSON.stringify(printData));

      console.log(`[DEBUG_PRINT] Envoi du résumé complet à Electron`);
      return await window.electronAPI.printSessionSummary(safePrintData);

    } catch (err) {
      console.error('[DEBUG_PRINT] Erreur impression Résumé :', err);
      return { success: false, message: err.message };
    }
  }
  /**
   * 4. COMMANDES BRUTES (ESC/POS)
   * Utilisé pour la coupe de papier ou l'ouverture du tiroir.
   */
  async sendRawCommands(commands, printerName = 'receipt') {
    if (!this.isElectron || !window.electronAPI) {
      return { success: false, message: 'Electron API not available' };
    }
    try {
      console.log(`[DEBUG_PRINT] Envoi de commandes brutes vers "${printerName}"`, commands);
      return await window.electronAPI.sendRawCommands({
        commands: commands,
        printerName: printerName
      });
    } catch (err) {
      console.error('[DEBUG_PRINT] Erreur commandes brutes :', err);
      return { success: false, message: err.message };
    }
  }

  async getAvailablePrinters() {
    if (this.isElectron && window.electronAPI) {
      try {
        return await window.electronAPI.getPrinters();
      } catch (err) {
        return [];
      }
    }
    return [];
  }
}

export const printingService = new PrintingService();
