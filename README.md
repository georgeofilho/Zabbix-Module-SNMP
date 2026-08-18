# Zabbix SNMP Mibs

_Read this in other languages: [![pt-br](https://img.shields.io/badge/lang-pt--br-green.svg)](README_pt.md)_

**Zabbix SNMP Mibs** is a modern and intuitive module for the Zabbix Web Interface that simplifies and centralizes the visualization and exploration of SNMP MIB (Management Information Base) files. It allows you to navigate through MIB directories, list SNMP objects, and view the original source code of MIB files directly from your browser.

Developed by **George Filho - SuporTI Soluções Técnicas**.

---

## 🎯 Main Features

- **MIB Browsing:** Easily navigate through MIB files stored in the default directories of your Zabbix server.
- **Object Exploration:** View a structured list of all SNMP objects (OID, Syntax, Access, Description) contained within a selected MIB file.
- **Source Code Viewer:** Click the view button or a shortcut to open the original source code of the MIB file in a high-resolution modal window.
- **Optimized Smart Reading:** Optimized processing (with no slow database queries) strictly focused on fast reading, rendering, and listing of MIB files.
- **Native Zabbix Integration:** Natively developed using Zabbix UI classes (`CHtmlPage`, `CController`, `CDiv`), making it fully compliant with the Zabbix 7.0+ Content Security Policy (CSP).

---

## 📋 Prerequisites

Before installing and using this module, ensure that:

1. You are running **Zabbix Frontend 7.0 LTS or higher**. (This module is specifically optimized for the Zabbix 7.0+ architecture).
2. The web server user (e.g., `www-data` or `apache`) has read permissions for the module directory and the directories where the MIBs are installed (usually `/usr/share/snmp/mibs/`).
3. The `snmp` package (and utilities like `snmptranslate`) is correctly installed and configured on the Zabbix server for native MIB parsing.

---

## 🚀 Installation

Installing modules in the Zabbix frontend is simple and fast.

1. **Download or clone this repository:**
   Download the module files to your server.

2. **Copy to the Zabbix modules directory:**
   Move the module folder to the `modules` directory of your Zabbix web interface. 
   **CRITICAL:** The folder name must be exactly `ZabbixSnmp` to match the module namespace.

   The default path is usually:
   ```bash
   /usr/share/zabbix/ui/modules/ZabbixSnmp
   # or
   /usr/share/zabbix/modules/ZabbixSnmp
   ```

3. **Register the Module in the Frontend:**
   - Log into the Zabbix web interface as a Super Admin.
   - Navigate to **Administration** → **Modules** (or General → Modules depending on your interface).
   - Click the **"Scan directory"** button in the top right corner.
   - The **"SNMP Mibs"** (or Zabbix SNMP) module should appear in the list.
   - Click **Enable** to activate it.

---

## 💻 How to Use

After activation, a new menu will be available to facilitate your daily operations.

1. Navigate to **SuporTI** → **SNMP Mibs** in the main menu.
2. In the top bar, **select the directory** where your MIBs are located.
3. In the second dropdown menu, **select the MIB file** you wish to explore.
4. The table will automatically populate with all extracted SNMP objects, showing their Name, Kind, OID, Attributes, and Description.
5. If desired, click the **View Source** button at the top of the screen to open the original MIB file code in text mode.

---

## 🛠️ Technical Details & Development References

This module is built strictly following the official Zabbix Module Development Guidelines for version 7.0+:

- **MVC Architecture:**
  - **Controllers:** Located in `actions/`. Handles routing, file processing, and system utility parsing.
  - **Views:** Located in `views/`. Renders the UI structure using Zabbix's internal UI classes (no outdated templates or database hacks).
- **UI Components:** Utilizes Zabbix 7.0 native `CHtmlPage` and `CTag` components for DOM manipulation.
- **Performance:** Scripts have been refactored to ensure maximum speed by completely removing Zabbix API calls (host/hostgroup logic) from views that are exclusively meant for file reading.

---

## 📄 License & Credits

**Copyright &copy; 2006-2026 by [George Filho - SuporTI Soluções Técnicas](https://georgeofilho.github.io).**

All rights reserved.
