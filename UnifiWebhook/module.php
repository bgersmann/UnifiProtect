<?php

declare(strict_types=1);

require_once __DIR__ . '/../libs/UnifiProtectTile.php';

// CLASS UnifiWebhook
class UnifiWebhook extends IPSModuleStrict
{
    use UnifiProtectTile;

    // Ident-Praefix der Variablen fuer automatisch eingelesene Automations
    private const AUTOMATION_PREFIX = 'AW_';

    /**
     * In contrast to Construct, this function is called only once when creating the instance and starting IP-Symcon.
     * Therefore, status variables and module properties which the module requires permanently should be created here.
     */
    public function Create():void
    {
        //Never delete this line!
        parent::Create();
        $this->SetVisualizationType(defined('INSTANCE_VISUALIZATION_TYPE_HTML') ? constant('INSTANCE_VISUALIZATION_TYPE_HTML') : 1);
        $this->RegisterPropertyString( 'webhooks', '[]' );
        // Vom Controller eingelesene Automations mit Webhook-Trigger; je Zeile in Symcon aktivierbar
        $this->RegisterPropertyString( 'automationWebhooks', '[]' );
        $this->RegisterPropertyString( 'TileName', '' );
        $this->RegisterAttributeString('webhooksOld', '[]');
        
    }


    /**
     * This function is called when deleting the instance during operation and when updating via "Module Control".
     * The function is not called when exiting IP-Symcon.
     */
    public function Destroy():void
    {
        parent::Destroy();
    }

    /**
     * The content can be overwritten in order to transfer a self-created configuration page.
     * This way, content can be generated dynamically.
     * In this case, the "form.json" on the file system is completely ignored.
     */
    public function GetConfigurationForm():string
    {
        // Get Form
        $form = json_decode(file_get_contents(__DIR__ . '/form.json'), true);

        // Automations mit Webhook-Trigger: werden ueber die inoffizielle API vom Controller
        // gelesen (die offizielle API kann Webhooks nur senden) und sind einzeln aktivierbar
        $available = (bool)$this->queryGateway('privApi_isEnabled');
        $form['elements'][] = [ 'type' => 'Label', 'bold' => true, 'caption' => 'Automations with webhook trigger' ];
        $form['elements'][] = [ 'type' => 'Label', 'caption' => 'Read automatically from the controller via the unofficial API. Activate the automations that should be available in IP-Symcon.' ];
        if (!$available) {
            $form['elements'][] = [ 'type' => 'Label', 'caption' => 'Unofficial API is not enabled or not configured in the gateway.' ];
        }
        $form['elements'][] = [
            'type'                        => 'List',
            'name'                        => 'automationWebhooks',
            'rowCount'                    => 6,
            'add'                         => false,
            'delete'                      => false,
            'loadValuesFromConfiguration' => false,
            'columns'                     => [
                [ 'caption' => 'Name', 'name' => 'Name', 'width' => 'auto', 'save' => true ],
                [ 'caption' => 'Webhook ID', 'name' => 'WebhookID', 'width' => '320px', 'save' => true ],
                [ 'caption' => 'Active in Protect', 'name' => 'ControllerEnabled', 'width' => '140px', 'save' => true ],
                [ 'caption' => 'Active in IP-Symcon', 'name' => 'Enabled', 'width' => '160px', 'save' => true, 'edit' => [ 'type' => 'CheckBox' ] ]
            ],
            'values'                      => $this->buildAutomationValues($available)
        ];
        $form['actions'][] = [ 'type' => 'Button', 'caption' => 'Read automations', 'onClick' => 'IPS_RequestAction($id, "ReloadAutomations", "");' ];

        return json_encode($form);
    }

    // Fragt das Gateway ueber den Datenfluss ab und liefert die deserialisierte Antwort
    private function queryGateway(string $api)
    {
        if (!$this->HasActiveParent()) {
            return false;
        }
        $data = @$this->SendDataToParent(json_encode([
            'DataID'     => '{BBE44630-5AEE-27A0-7D2E-E1D2D776B83B}',
            'Api'        => $api,
            'InstanceID' => $this->InstanceID,
            'Param1'     => '',
            'ID'         => ''
        ]));
        if ($data === false || $data === null) {
            return false;
        }
        return @unserialize($data);
    }

    // Gespeicherte Zeilen der Automations-Liste
    private function getAutomationRows(): array
    {
        $rows = json_decode($this->ReadPropertyString('automationWebhooks'), true);
        return is_array($rows) ? $rows : [];
    }

    // Variablen-Ident einer Automation (nur Buchstaben/Ziffern der Webhook-ID)
    private function automationIdent(string $webhookID): string
    {
        $slug = (string)preg_replace('/[^a-zA-Z0-9]/', '', $webhookID);
        return $slug === '' ? '' : self::AUTOMATION_PREFIX . $slug;
    }

    /**
     * Zeilen fuer die Automations-Liste: die vom Controller gemeldeten Automations mit
     * Webhook-Trigger, ergaenzt um die gespeicherte Auswahl "Aktiv in IP-Symcon".
     * Ist der Controller nicht erreichbar, bleiben die gespeicherten Zeilen erhalten.
     */
    private function buildAutomationValues(bool $available): array
    {
        $stored = [];
        foreach ($this->getAutomationRows() as $row) {
            if (is_array($row) && isset($row['WebhookID'])) {
                $stored[(string)$row['WebhookID']] = $row;
            }
        }
        $automations = $available ? $this->queryGateway('privApi_getWebhookAutomations') : false;
        if (!is_array($automations)) {
            return array_values($stored);
        }
        $values = [];
        foreach ($automations as $automation) {
            if (!is_array($automation) || empty($automation['webhookId'])) {
                continue;
            }
            $webhookID = (string)$automation['webhookId'];
            $values[] = [
                'Name'              => (string)($automation['name'] ?? $webhookID),
                'WebhookID'         => $webhookID,
                // reine Anzeige (Text), nicht bearbeitbar
                'ControllerEnabled' => $this->Translate(!empty($automation['enabled']) ? 'Yes' : 'No'),
                'Enabled'           => (bool)($stored[$webhookID]['Enabled'] ?? false)
            ];
        }
        return $values;
    }

    /**
     * Is executed when "Apply" is pressed on the configuration page and immediately after the instance has been created.
     */
    public function ApplyChanges():void
    {
        parent::ApplyChanges();
        $this->SetVisualizationType(defined('INSTANCE_VISUALIZATION_TYPE_HTML') ? constant('INSTANCE_VISUALIZATION_TYPE_HTML') : 1);
        $webhooksOldArr = json_decode($this->ReadAttributeString('webhooksOld'), true);
        if (!is_array($webhooksOldArr)) {
            $webhooksOldArr = [];
        }
        $webhooksArr = json_decode($this->ReadPropertyString('webhooks'), true);
        if (!is_array($webhooksArr)) {
            $webhooksArr = [];
        }
        $vpos = 1;
        $currentWebhookNames = [];
        $optionsExecute = json_encode([
            [
                'Caption' => $this->Translate('Ausführen...'),
                'Color' => 65280,
                'IconActive' => false,
                'IconValue' => '',
                'Value' => 1
            ]
        ], JSON_UNESCAPED_UNICODE);
        foreach ($webhooksArr as $webhook) {
            if (!isset($webhook['Name'], $webhook['WebhookID'])) {
                continue;
            }
            $name = $webhook['Name'] . str_replace('-', '_', $webhook['WebhookID']);
            $currentWebhookNames[] = $name;
            $this->MaintainVariable($name, $webhook['Name'], 1, [ 'PRESENTATION' => VARIABLE_PRESENTATION_ENUMERATION,'LAYOUT'=> 2, 'OPTIONS'=> $optionsExecute, 'ICON'=> 'bell-ring'], $vpos++, 1);
            $this->MaintainAction($name, true);
            $this->SetValue($name, 1);
            $this->SendDebug(__FUNCTION__, 'Webhook: '.$name, 0);
        }
        foreach ($webhooksOldArr as $webhook) {
            if (!isset($webhook['Name'], $webhook['WebhookID'])) {
                continue;
            }
            $name = $webhook['Name'] . str_replace('-', '_', $webhook['WebhookID']);
            if (!in_array($name, $currentWebhookNames, true)) {
                $this->MaintainVariable($name, $webhook['Name'], 1, '', 0, 0);
            }
        }

        $this->WriteAttributeString('webhooksOld', $this->ReadPropertyString('webhooks'));
        $this->SendDebug(__FUNCTION__, $this->ReadPropertyString('webhooks'), 0);

        // Automatisch eingelesene Automations: Variable nur fuer in Symcon aktivierte Zeilen
        $validAutomationIdents = [];
        foreach ($this->getAutomationRows() as $row) {
            if (!is_array($row) || empty($row['Enabled']) || empty($row['WebhookID'])) {
                continue;
            }
            $ident = $this->automationIdent((string)$row['WebhookID']);
            if ($ident === '') {
                continue;
            }
            $validAutomationIdents[$ident] = true;
            // Nur anlegen, wenn die Variable fehlt - der Name gehoert danach dem Nutzer
            if (@$this->GetIDForIdent($ident) === false) {
                $this->MaintainVariable($ident, (string)($row['Name'] ?? $row['WebhookID']), 1, [ 'PRESENTATION' => VARIABLE_PRESENTATION_ENUMERATION,'LAYOUT'=> 2, 'OPTIONS'=> $optionsExecute, 'ICON'=> 'bell-ring'], $vpos, 1);
            }
            $vpos++;
            $this->MaintainAction($ident, true);
            $this->SetValue($ident, 1);
        }
        // Variablen deaktivierter oder am Controller geloeschter Automations entfernen
        foreach (IPS_GetChildrenIDs($this->InstanceID) as $childID) {
            $object = IPS_GetObject($childID);
            if (($object['ObjectType'] ?? 0) !== 2) {
                continue;
            }
            $ident = (string)($object['ObjectIdent'] ?? '');
            if (strpos($ident, self::AUTOMATION_PREFIX) === 0 && !isset($validAutomationIdents[$ident])) {
                $this->UnregisterVariable($ident);
            }
        }

        // Kachel (HTML-SDK) mit der aktuellen Webhook-Liste aktualisieren
        $this->TileUpdate($this->TileFromConfig());

        // Set status
        $this->SetStatus(102);
    }

    private function TileKind(): string
    {
        return 'webhooks';
    }

    private function TileRefresh(): void
    {
        $this->TileUpdate($this->TileFromConfig());
    }

    private function TileFromConfig(): array
    {
        $hooks = [];
        $webhooksArr = json_decode($this->ReadPropertyString('webhooks'), true);
        if (is_array($webhooksArr)) {
            foreach ($webhooksArr as $webhook) {
                if (!isset($webhook['Name'], $webhook['WebhookID'])) {
                    continue;
                }
                $hooks[] = [
                    'ident' => $webhook['Name'] . str_replace('-', '_', $webhook['WebhookID']),
                    'name'  => $webhook['Name']
                ];
            }
        }
        // In Symcon aktivierte Automations ebenfalls als Button anbieten
        foreach ($this->getAutomationRows() as $row) {
            if (!is_array($row) || empty($row['Enabled']) || empty($row['WebhookID'])) {
                continue;
            }
            $ident = $this->automationIdent((string)$row['WebhookID']);
            if ($ident !== '') {
                $hooks[] = [ 'ident' => $ident, 'name' => (string)($row['Name'] ?? $row['WebhookID']) ];
            }
        }
        return [
            'name'  => $this->TileDisplayName(),
            'hooks' => $hooks
        ];
    }


    /**
     * This function sends the text message to all of his children.
     *
     * @param string $text Text message
     */
    public function Send(string $api, string $param1):void
    {
        if ($this->HasActiveParent()) {
			$test=$this->SendDataToParent(json_encode(['DataID' => '{BBE44630-5AEE-27A0-7D2E-E1D2D776B83B}',
					'Api' => $api,
					'InstanceID' => $this->InstanceID,
					'Param1' => $param1
					]));
            return;
        }
    }

    public function RequestAction($ident, $value):void
    {
        // Formular-Button: Automations neu vom Controller einlesen
        if ($ident === 'ReloadAutomations') {
            $available = (bool)$this->queryGateway('privApi_isEnabled');
            $this->UpdateFormField('automationWebhooks', 'values', json_encode($this->buildAutomationValues($available)));
            return;
        }
        // Automatisch eingelesene Automation ausloesen
        if (strpos((string)$ident, self::AUTOMATION_PREFIX) === 0) {
            foreach ($this->getAutomationRows() as $row) {
                if (is_array($row) && !empty($row['Enabled']) && $this->automationIdent((string)($row['WebhookID'] ?? '')) === $ident) {
                    if ($value == 1) {
                        $this->SendDebug(__FUNCTION__, 'Automation ' . ($row['Name'] ?? '') . ' wird ausgeführt.', 0);
                        $this->Send('setAlarmManager', (string)$row['WebhookID']);
                    }
                    $this->SetValue($ident, 1);
                    return;
                }
            }
            return;
        }
        $webhooksArr= json_decode($this->ReadPropertyString('webhooks'), true);
        foreach ($webhooksArr as $webhook) {
            $name = $webhook['Name'].str_replace("-","_",$webhook['WebhookID']);
            if ($ident == $name) {
                if ($value==1) {
                    $optionsInProgress = json_encode([
                        [
                            'Caption' => $this->Translate('Wird ausgeführt...'),
                            'Color' => 16711680,
                            'IconActive' => false,
                            'IconValue' => '',
                            'Value' => 0
                        ]
                    ], JSON_UNESCAPED_UNICODE);
                    $optionsExecute = json_encode([
                        [
                            'Caption' => $this->Translate('Ausführen...'),
                            'Color' => 65280,
                            'IconActive' => false,
                            'IconValue' => '',
                            'Value' => 1
                        ]
                    ], JSON_UNESCAPED_UNICODE);
                    $this->MaintainVariable( $name, $webhook['Name'], 1, [ 'PRESENTATION' => VARIABLE_PRESENTATION_ENUMERATION,'LAYOUT'=> 2, 'OPTIONS'=> $optionsInProgress, 'ICON'=> 'bell-ring'], 0, 1);
					$this->SetValue( $ident, 0);
                    $this->SendDebug(__FUNCTION__, 'Webhook '.$webhook['Name'].' wird ausgeführt.', 0);
                    $this->Send('setAlarmManager', $webhook['WebhookID']);
                    $this->MaintainVariable( $name, $webhook['Name'], 1, [ 'PRESENTATION' => VARIABLE_PRESENTATION_ENUMERATION,'LAYOUT'=> 2, 'OPTIONS'=> $optionsExecute, 'ICON'=> 'bell-ring'], 0, 1);
                    $this->SetValue( $ident, 1);
                }
            }
        }        
        return;
    }

}