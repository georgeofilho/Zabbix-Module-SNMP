# Zabbix SNMP Mibs

_Leia isso em outros idiomas: [![en](https://img.shields.io/badge/lang-en-blue.svg)](README.md)_

O **Zabbix SNMP Mibs** é um módulo moderno e intuitivo para a Interface Web do Zabbix que simplifica e centraliza a visualização e exploração de arquivos MIB (Management Information Base) SNMP. Ele permite navegar por diretórios de MIBs, listar objetos SNMP e visualizar o código-fonte de arquivos MIB diretamente do navegador.

Desenvolvido por **George Filho**.

---

## 🎯 Principais Funcionalidades

- **Navegação de MIBs:** Navegue facilmente pelos arquivos MIB armazenados nos diretórios padrão do seu servidor Zabbix.
- **Exploração de Objetos:** Visualize uma lista estruturada de todos os objetos SNMP (OID, Sintaxe, Acesso, Descrição) contidos dentro de um arquivo MIB selecionado.
- **Visualização de Código-Fonte:** Clique no botão de visualização ou no atalho para abrir o código-fonte original do arquivo MIB em uma janela modal de alta resolução.
- **Leitura Inteligente Otimizada:** Processamento otimizado (sem consultas lentas ao banco de dados) focado inteiramente na leitura, renderização e listagem rápida dos arquivos MIB.
- **Integração Nativa com Zabbix:** Desenvolvido nativamente utilizando as classes de UI do Zabbix (`CHtmlPage`, `CController`, `CDiv`), compatível com o Content Security Policy (CSP) do Zabbix 7.0+.

---

## 📋 Pré-requisitos

Antes de instalar e utilizar este módulo, certifique-se de que:

1. Você está utilizando o **Zabbix Frontend 7.0 LTS ou superior**. (Este módulo foi otimizado especificamente para a arquitetura do Zabbix 7.0+).
2. O usuário do servidor web (ex: `www-data` ou `apache`) possui permissão de leitura nos diretórios dos módulos e nos diretórios onde as MIBs estão instaladas (geralmente `/usr/share/snmp/mibs/`).
3. O pacote `snmp` (e utilitários como `snmptranslate`) está instalado e configurado corretamente no servidor Zabbix para leitura nativa dos arquivos MIB.

---

## 🚀 Instalação

A instalação de módulos na interface web do Zabbix é simples e rápida.

1. **Baixe ou clone este repositório:**
   Baixe os arquivos do módulo para o seu servidor.

2. **Copie para o diretório de módulos do Zabbix:**
   Mova a pasta do módulo para o diretório `modules` da sua interface web do Zabbix.
   **CRÍTICO:** O nome da pasta deve ser exatamente `ZabbixSnmp` para corresponder ao namespace do módulo.

   O caminho padrão geralmente é:

   ```bash
   /usr/share/zabbix/ui/modules/ZabbixSnmp
   # ou
   /usr/share/zabbix/modules/ZabbixSnmp
   ```

3. **Registre o Módulo no Frontend:**
   - Acesse a interface web do Zabbix como Super Admin.
   - Navegue até **Administração** → **Módulos** (ou Geral → Módulos dependendo da sua interface).
   - Clique no botão **"Verificar diretório"** (Scan directory) no canto superior direito.
   - O módulo **"SNMP Mibs"** (ou Zabbix SNMP) deve aparecer na lista.
   - Clique em **Habilitar** (Enable) para ativá-lo.

---

## 💻 Como Utilizar

Após a ativação, um novo menu estará disponível para facilitar suas operações diárias.

1. Navegue até **SuporTI** → **SNMP Mibs** no menu principal.
2. Na barra superior, **selecione o diretório** onde suas MIBs estão localizadas.
3. No segundo menu suspenso, **selecione o arquivo MIB** que deseja explorar.
4. A tabela será populada automaticamente com todos os objetos SNMP extraídos, mostrando Nome, Tipo, OID, Atributos e Descrição.
5. Se desejar, clique no botão **View Source** no topo da tela para abrir o código original do arquivo MIB em modo texto.

---

## 🛠️ Detalhes Técnicos & Referências de Desenvolvimento

Este módulo foi construído seguindo rigorosamente as Diretrizes Oficiais de Desenvolvimento de Módulos do Zabbix para a versão 7.0+:

- **Arquitetura MVC:**
  - **Controllers:** Localizados em `actions/`. Manipulam o roteamento, processamento de arquivos e parse via utilitários do sistema.
  - **Views:** Localizadas em `views/`. Renderizam a estrutura UI utilizando classes internas do Zabbix (sem templates antigos ou hacks no banco).
- **Componentes UI:** Utiliza os componentes nativos `CHtmlPage` e `CTag` do Zabbix 7.0 para manipulação do DOM.
- **Desempenho (Performance):** Scripts refatorados para garantir velocidade máxima ao não realizar chamadas de API do Zabbix (host/hostgroup) em telas exclusivamente de leitura de arquivos.

## 📂 Estrutura de Diretórios

Esta é a estrutura de arquivos padrão do módulo Zabbix SNMP Mibs:

```text
ZabbixSnmp/
├── manifest.json                  # Configuração do módulo
├── Module.php                     # Classe principal do módulo e registro de menu
├── README.md                      # Documentação em Inglês
├── README_pt.md                   # Documentação em Português
├── actions/
│   ├── Snmp.php                   # Controller da página visualizadora de MIBs
│   ├── SnmpItemCreate.php         # Controller para criação de itens
│   ├── SnmpSource.php             # Endpoint para leitura do código-fonte da MIB
│   ├── SnmpTemplateCreate.php     # Controller para criação de templates
│   └── SnmpWalk.php               # Controller da página SNMP Walk
├── assets/
│   ├── css/
│   │   └── snmp.css               # Estilos principais do módulo
│   └── images/
│       ├── image-01.png           # Imagens demonstrativas
│       ├── image-02.png
│       ├── image-03.png
│       ├── image-04.png
│       ├── image-05.png
│       └── image-06.png
├── lib/
│   ├── MibRepository.php          # Lógica de leitura e descoberta de arquivos MIB
│   ├── SnmpConnectionMapper.php   # Lógica de mapeamento de conexões SNMP
│   └── ViewRenderer.php           # Renderizador de UI
└── views/
    ├── snmp.php                   # Layout da página visualizadora de MIBs
    └── snmp.walk.php              # Layout da página SNMP Walk
```

---

## 🖼️ Imagens (Screenshots)

Esta seção demonstra os recursos visuais do módulo.

### 1. Visualização Principal de MIBs
![Visão Principal](assets/images/image-01.png)

_A interface primária mostrando o arquivo MIB selecionado, o botão de visualização do código e a tabela estruturada contendo todos os objetos SNMP extraídos._

### 2. Janela de Visualização de Código
![Código Fonte](assets/images/image-02.png)

_O visualizador de texto integrado permite ler as definições originais das MIBs instantaneamente sem precisar sair da interface do Zabbix._

### 3. Execução de SNMP Walk
![SNMP Walk](assets/images/image-03.png)

_Layout de teste em tempo real exibindo uma consulta SNMP Walk sendo executada contra um host._

### 4. Criação de Itens SNMP
![Criação de Itens](assets/images/image-04.png)

_Crie itens do Zabbix diretamente a partir de objetos SNMP encontrados nas MIBs com OIDs e parâmetros preenchidos automaticamente._

### 5. Criação de Templates SNMP
![Criação de Templates](assets/images/image-05.png)

_Inicialize templates completos do Zabbix importando rapidamente múltiplos objetos SNMP de uma só vez, diretamente do explorador de MIBs._

### 6. Configurações Avançadas da Interface
![Configurações](assets/images/image-06.png)

_Visualize e gerencie configurações avançadas e detalhes da interface para otimizar seu fluxo de análise de MIBs._

---

## 📄 Licença & Créditos

**Copyright &copy; 2006-2026 por [George Filho](https://georgeofilho.github.io).**

Todos os direitos reservados.
