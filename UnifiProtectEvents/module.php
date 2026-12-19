<?php

declare(strict_types=1);

require_once __DIR__ . '/../libs/UnifiProtectTile.php';

	class UnifiProtectEvents extends IPSModuleStrict
	{
		use UnifiProtectTile;

		public const DEFAULT_WS_URL = '192.168.1.1';
		public function Create():void
		{
			//Never delete this line!
			parent::Create();
			$this->SetVisualizationType(defined('INSTANCE_VISUALIZATION_TYPE_HTML') ? constant('INSTANCE_VISUALIZATION_TYPE_HTML') : 1);
			$this->RegisterPropertyString( 'ServerAddress', '192.168.178.1' );
			$this->RegisterPropertyString( 'APIKey', '' );
			$this->RegisterPropertyString( 'TileName', '' );
			// Sicherheitsnetz: Events ohne Endemeldung (z.B. Update/Neustart des Controllers
			// waehrend eines Events) nach dieser Zeit automatisch beenden
			$this->RegisterPropertyInteger( 'EventTimeout', 300 );
			$this->RegisterTimer( 'Cleanup Events', 0, "UNIFIPEV_cleanupEvents(\$_IPS['TARGET']);" );
			$this->RegisterPropertyString( 'SmartDetectSelections', '[]' );
			$this->RegisterPropertyBoolean( 'motionGlobal', false );
			$this->RegisterPropertyBoolean( 'smartGlobal', false );
			$this->RegisterPropertyBoolean( 'sensorGlobal', false );
			$this->RegisterPropertyBoolean( 'lineGlobal', false );
			$this->RegisterPropertyBoolean( 'smartAudioGlobal', false );
			$this->RegisterPropertyBoolean( 'ringGlobal', false );
			$this->RegisterPropertyBoolean( 'sensorExtremeValuesGlobal', false );
			$this->RegisterPropertyBoolean( 'sensorWaterLeakGlobal', false );
			$this->RegisterPropertyBoolean( 'sensorTamperGlobal', false );
			$this->RegisterPropertyBoolean( 'sensorBatteryLowGlobal', false );
			$this->RegisterPropertyBoolean( 'sensorAlarmGlobal', false );
			$this->RegisterPropertyBoolean( 'sensorOpenedGlobal', false );
			$this->RegisterPropertyBoolean( 'sensorClosedGlobal', false );
			$this->RegisterPropertyBoolean( 'lightMotionGlobal', false );
			$this->RegisterPropertyBoolean( 'smartDetectLoiterZoneGlobal', false );
			// Erkannte Kennzeichen und Gesichter: Variablen + Abschnitt in der Kachel.
			// 'detectDetails' holt Kennzeichen/Namen ueber die inoffizielle API des Gateways;
			// ohne sie wird nur gemeldet, DASS und WO etwas erkannt wurde.
			$this->RegisterPropertyBoolean( 'detectPlates', false );
			$this->RegisterPropertyBoolean( 'detectFaces', false );
			$this->RegisterPropertyBoolean( 'detectDetails', true );
			$this->RegisterAttributeString( 'Detections', '[]' );
			$this->RegisterTimer( 'Fetch Detections', 0, "UNIFIPEV_fetchDetections(\$_IPS['TARGET']);" );
		}

		public function GetCompatibleParents(): string
        {
            return json_encode([
                'type' => 'connect',
                'moduleIDs' => [
                    '{D68FD31F-0E90-7019-F16C-1949BD3079EF}'
                ]
            ]);
        }
		public function Destroy():void
		{
			//Never delete this line!
			parent::Destroy();
		}

		public function ApplyChanges():void
		{
			//Never delete this line!
			parent::ApplyChanges();
			$this->SetVisualizationType(defined('INSTANCE_VISUALIZATION_TYPE_HTML') ? constant('INSTANCE_VISUALIZATION_TYPE_HTML') : 1);
			$this->SetSummary($this->ReadPropertyString('ServerAddress'));
			$this->MaintainVariable( 'motionGlobal',  $this->Translate('global motion detect') , 0, [ 'PRESENTATION' => VARIABLE_PRESENTATION_VALUE_PRESENTATION, 'ICON'=> 'sensor','OPTIONS'=>'[{"Value":false,"Caption":"Keine Bewegung","IconValue":"sensor","IconActive":true,"ColorActive":true,"ColorValue":16077123},{"Value":true,"Caption":"Bewegung erkannt","IconValue":"sensor-on","IconActive":true,"ColorActive":true,"ColorValue":1692672}]'], 0, $this->ReadPropertyBoolean('motionGlobal'));
			$this->MaintainVariable( 'smartGlobal',  $this->Translate('global smart detect') , 0, [ 'PRESENTATION' => VARIABLE_PRESENTATION_VALUE_PRESENTATION, 'ICON'=> 'sensor','OPTIONS'=>'[{"Value":false,"Caption":"Keine Bewegung","IconValue":"sensor","IconActive":true,"ColorActive":true,"ColorValue":16077123},{"Value":true,"Caption":"Bewegung erkannt","IconValue":"sensor-on","IconActive":true,"ColorActive":true,"ColorValue":1692672}]'], 0, $this->ReadPropertyBoolean('smartGlobal'));
			$this->MaintainVariable( 'sensorGlobal',  $this->Translate('global sensor detect') , 0, [ 'PRESENTATION' => VARIABLE_PRESENTATION_VALUE_PRESENTATION, 'ICON'=> 'sensor','OPTIONS'=>'[{"Value":false,"Caption":"Keine Bewegung","IconValue":"sensor","IconActive":true,"ColorActive":true,"ColorValue":16077123},{"Value":true,"Caption":"Bewegung erkannt","IconValue":"sensor-on","IconActive":true,"ColorActive":true,"ColorValue":1692672}]'], 0, $this->ReadPropertyBoolean('sensorGlobal'));
			$this->MaintainVariable( 'lineGlobal',  $this->Translate('global line detect') , 0, [ 'PRESENTATION' => VARIABLE_PRESENTATION_VALUE_PRESENTATION, 'ICON'=> 'sensor','OPTIONS'=>'[{"Value":false,"Caption":"Keine Bewegung","IconValue":"sensor","IconActive":true,"ColorActive":true,"ColorValue":16077123},{"Value":true,"Caption":"Bewegung erkannt","IconValue":"sensor-on","IconActive":true,"ColorActive":true,"ColorValue":1692672}]'], 0, $this->ReadPropertyBoolean('lineGlobal'));
			$this->MaintainVariable( 'smartAudioGlobal',  $this->Translate('global smart audio detect') , 0, [ 'PRESENTATION' => VARIABLE_PRESENTATION_VALUE_PRESENTATION, 'ICON'=> 'sensor','OPTIONS'=>'[{"Value":false,"Caption":"Keine Bewegung","IconValue":"sensor","IconActive":true,"ColorActive":true,"ColorValue":16077123},{"Value":true,"Caption":"Bewegung erkannt","IconValue":"sensor-on","IconActive":true,"ColorActive":true,"ColorValue":1692672}]'], 0, $this->ReadPropertyBoolean('smartAudioGlobal'));
			$this->MaintainVariable( 'ringGlobal',  $this->Translate('global ring detect') , 0, [ 'PRESENTATION' => VARIABLE_PRESENTATION_VALUE_PRESENTATION, 'ICON'=> 'sensor','OPTIONS'=>'[{"Value":false,"Caption":"Keine Bewegung","IconValue":"sensor","IconActive":true,"ColorActive":true,"ColorValue":16077123},{"Value":true,"Caption":"Bewegung erkannt","IconValue":"sensor-on","IconActive":true,"ColorActive":true,"ColorValue":1692672}]'], 0, $this->ReadPropertyBoolean('ringGlobal'));
			$this->MaintainVariable( 'sensorExtremeValuesGlobal',  $this->Translate('global sensor extreme values detect') , 0, [ 'PRESENTATION' => VARIABLE_PRESENTATION_VALUE_PRESENTATION, 'ICON'=> 'sensor','OPTIONS'=>'[{"Value":false,"Caption":"Keine Bewegung","IconValue":"sensor","IconActive":true,"ColorActive":true,"ColorValue":16077123},{"Value":true,"Caption":"Bewegung erkannt","IconValue":"sensor-on","IconActive":true,"ColorActive":true,"ColorValue":1692672}]'], 0, $this->ReadPropertyBoolean('sensorExtremeValuesGlobal'));
			$this->MaintainVariable( 'sensorWaterLeakGlobal',  $this->Translate('global sensor water leak detect') , 0, [ 'PRESENTATION' => VARIABLE_PRESENTATION_VALUE_PRESENTATION, 'ICON'=> 'sensor','OPTIONS'=>'[{"Value":false,"Caption":"Keine Bewegung","IconValue":"sensor","IconActive":true,"ColorActive":true,"ColorValue":16077123},{"Value":true,"Caption":"Bewegung erkannt","IconValue":"sensor-on","IconActive":true,"ColorActive":true,"ColorValue":1692672}]'], 0, $this->ReadPropertyBoolean('sensorWaterLeakGlobal'));
			$this->MaintainVariable( 'sensorTamperGlobal',  $this->Translate('global sensor tamper detect') , 0, [ 'PRESENTATION' => VARIABLE_PRESENTATION_VALUE_PRESENTATION, 'ICON'=> 'sensor','OPTIONS'=>'[{"Value":false,"Caption":"Keine Bewegung","IconValue":"sensor","IconActive":true,"ColorActive":true,"ColorValue":16077123},{"Value":true,"Caption":"Bewegung erkannt","IconValue":"sensor-on","IconActive":true,"ColorActive":true,"ColorValue":1692672}]'], 0, $this->ReadPropertyBoolean('sensorTamperGlobal'));
			$this->MaintainVariable( 'sensorBatteryLowGlobal',  $this->Translate('global sensor battery low detect') , 0, [ 'PRESENTATION' => VARIABLE_PRESENTATION_VALUE_PRESENTATION, 'ICON'=> 'sensor','OPTIONS'=>'[{"Value":false,"Caption":"Keine Bewegung","IconValue":"sensor","IconActive":true,"ColorActive":true,"ColorValue":16077123},{"Value":true,"Caption":"Bewegung erkannt","IconValue":"sensor-on","IconActive":true,"ColorActive":true,"ColorValue":1692672}]'], 0, $this->ReadPropertyBoolean('sensorBatteryLowGlobal'));
			$this->MaintainVariable( 'sensorAlarmGlobal',  $this->Translate('global sensor alarm detect') , 0, [ 'PRESENTATION' => VARIABLE_PRESENTATION_VALUE_PRESENTATION, 'ICON'=> 'sensor','OPTIONS'=>'[{"Value":false,"Caption":"Keine Bewegung","IconValue":"sensor","IconActive":true,"ColorActive":true,"ColorValue":16077123},{"Value":true,"Caption":"Bewegung erkannt","IconValue":"sensor-on","IconActive":true,"ColorActive":true,"ColorValue":1692672}]'], 0, $this->ReadPropertyBoolean('sensorAlarmGlobal'));
			$this->MaintainVariable( 'sensorOpenedGlobal',  $this->Translate('global sensor opened detect') , 0, [ 'PRESENTATION' => VARIABLE_PRESENTATION_VALUE_PRESENTATION, 'ICON'=> 'sensor','OPTIONS'=>'[{"Value":false,"Caption":"Keine Bewegung","IconValue":"sensor","IconActive":true,"ColorActive":true,"ColorValue":16077123},{"Value":true,"Caption":"Bewegung erkannt","IconValue":"sensor-on","IconActive":true,"ColorActive":true,"ColorValue":1692672}]'], 0, $this->ReadPropertyBoolean('sensorOpenedGlobal'));
			$this->MaintainVariable( 'sensorClosedGlobal',  $this->Translate('global sensor closed detect') , 0, [ 'PRESENTATION' => VARIABLE_PRESENTATION_VALUE_PRESENTATION, 'ICON'=> 'sensor','OPTIONS'=>'[{"Value":false,"Caption":"Keine Bewegung","IconValue":"sensor","IconActive":true,"ColorActive":true,"ColorValue":16077123},{"Value":true,"Caption":"Bewegung erkannt","IconValue":"sensor-on","IconActive":true,"ColorActive":true,"ColorValue":1692672}]'], 0, $this->ReadPropertyBoolean('sensorClosedGlobal'));
			$this->MaintainVariable( 'lightMotionGlobal',  $this->Translate('global light motion detect') , 0, [ 'PRESENTATION' => VARIABLE_PRESENTATION_VALUE_PRESENTATION, 'ICON'=> 'sensor','OPTIONS'=>'[{"Value":false,"Caption":"Keine Bewegung","IconValue":"sensor","IconActive":true,"ColorActive":true,"ColorValue":16077123},{"Value":true,"Caption":"Bewegung erkannt","IconValue":"sensor-on","IconActive":true,"ColorActive":true,"ColorValue":1692672}]'], 0, $this->ReadPropertyBoolean('lightMotionGlobal'));
			$this->MaintainVariable( 'smartDetectLoiterZoneGlobal',  $this->Translate('global smart detect loiter zone') , 0, [ 'PRESENTATION' => VARIABLE_PRESENTATION_VALUE_PRESENTATION, 'ICON'=> 'sensor','OPTIONS'=>'[{"Value":false,"Caption":"Keine Bewegung","IconValue":"sensor","IconActive":true,"ColorActive":true,"ColorValue":16077123},{"Value":true,"Caption":"Bewegung erkannt","IconValue":"sensor-on","IconActive":true,"ColorActive":true,"ColorValue":1692672}]'], 0, $this->ReadPropertyBoolean('smartDetectLoiterZoneGlobal'));
			$this->maintainDetectionVariables();
			$this->synchronizeConfiguredVariables();
			// Variablen mit dem Event-Buffer abgleichen: der Buffer ist nach einem Neustart leer,
			// die Variablen sind persistiert - haengengebliebene "aktiv"-Zustaende werden so
			// zurueckgesetzt und Kachel und Variablen zeigen wieder dasselbe
			$this->syncEventVariables($this->readActiveEvents());
			// Set status
			$APIKey = $this->ReadPropertyString( 'APIKey' );
        	if (empty($APIKey))
			{
				// instance inactive
				$this->SetStatus( 104 );
				$this->SetTimerInterval( 'Cleanup Events', 0 );
			} else {
				// instance active: vorher pruefen, ob der verbundene WS Client wirklich
				// die Event-Subscription dieser Instanz nutzt (siehe checkWsParent)
				if (IPS_GetKernelRunlevel() == KR_READY && !$this->checkWsParent()) {
					$this->SetStatus( 203 );
				} else {
					$this->SetStatus( 102 );
				}
				$this->SetSummary($this->ReadPropertyString("ServerAddress"));
				// Kachel aktualisieren (z.B. geaenderter Anzeigename)
				$this->TileUpdate($this->TileFromEvents());
				// Bereinigung haengender Events: einmal pro Minute pruefen
				$this->SetTimerInterval( 'Cleanup Events', $this->ReadPropertyInteger('EventTimeout') > 0 ? 60000 : 0 );
			}
		}

		public function Send():void
		{
			$this->SendDataToParent(json_encode(['DataID' => '{900DB6C2-D4A8-5EC0-59E6-DB62AFB88853}']));
		}

		public function ReceiveData($JSONString):string
		{
			$data = json_decode($JSONString);
			if (isset($data->Buffer)) {
				$this->HandleEvent(hex2bin($data->Buffer));
			} else {
				$this->SendDebug('UNIFIPEV', 'ReceiveData: Ungültige Daten empfangen', 0);
			}
			return "";
		}

		/**
		 * Verarbeitet ein Protect-Event und setzt je nach Event-Typ eine Variable auf true/false.
		 * @param string $eventJson JSON-String eines Events ({"type":"add|update|remove","item":{...}})
		 */
		public function HandleEvent(string $eventJson):void
		{
			$this->SendDebug('UNIFIPEV', $eventJson, 0);
			$event = json_decode($eventJson, true);
			if (!isset($event['item']['type'])) {
				$this->SendDebug('UNIFIPEV', 'Ungültiges Event empfangen', 0);
				return;
			}
			$typeRaw = (string)$event['item']['type'];
			$type = $this->normalizeEventType($typeRaw);
			$deviceID = $event['item']['device'] ?? null;
			$eventID = $event['item']['id'] ?? null;
			$eventType=$event['type'];		
			$smartDetectionEvent = in_array($type, ['smartDetectZone', 'smartDetectLine', 'smartDetectLoiterZone'], true);
			$Bufferdata = $this->GetBuffer("activeEvents");
			$this->SendDebug('UNIFIPEV',$Bufferdata,0);
			if ($Bufferdata=="") {
				$activeEvents=array();
			} else {
				$activeEvents=json_decode($Bufferdata,true);
			}
			$smartDetectTypesPayload = $event['item']['smartDetectTypes'] ?? [];
			if ($eventType=='add') {
				$eventData = [
					'deviceID'=> $deviceID,
					'type' => $type,
					'Start'=> $event['item']['start'] ?? 0
				];
				if ($smartDetectionEvent) {
					$eventData['smartDetectTypes'] = $smartDetectTypesPayload;
				}
				$activeEvents[]=[$eventID => $eventData];
			} else {			
				if ($smartDetectionEvent && !empty($smartDetectTypesPayload)) {
					foreach ($activeEvents as $index => $storedEvent) {
						if (array_key_exists($eventID, $storedEvent)) {
							$activeEvents[$index][$eventID]['smartDetectTypes'] = $smartDetectTypesPayload;
						}
					}
				}
				if (isset($event['item']['end'])) {
					$this->SendDebug('UNIFIPEV',$eventID,0);
					foreach ($activeEvents as $index => $storedEvent) {
						if (array_key_exists($eventID, $storedEvent)) {
							unset($activeEvents[$index]);							
						}
					}
				}
			}
			$this->SetBuffer("activeEvents", json_encode($activeEvents));
			$this->SendDebug('UNIFIPEV',json_encode($activeEvents),0);
			// Erkannte Kennzeichen / Gesichter vormerken (vor der Kachel, damit sie den Eintrag schon zeigt)
			if (is_string($eventID) && $eventID !== '' && is_string($deviceID)) {
				$this->trackDetections($eventID, $deviceID, is_array($smartDetectTypesPayload) ? $smartDetectTypesPayload : [], isset($event['item']['end']), (int)($event['item']['start'] ?? 0));
			}
			// Kachel (HTML-SDK) mit der aktuellen Ereignisliste aktualisieren
			$this->TileUpdate($this->TileFromEvents($activeEvents));
			// Logik für Smart Detection Events
			$allowedTypes = ['smartDetectZone', 'motion', 'sensorMotion', 'smartDetectLine', 'smartAudioDetect', 'ring', 'sensorExtremeValues', 'sensorWaterLeak', 'sensorTamper', 'sensorBatteryLow', 'sensorAlarm', 'sensorOpened', 'sensorClosed', 'sensorSmokeTest', 'lightMotion', 'smartDetectLoiterZone'];
			if (!in_array($type, $allowedTypes, true)) {
				$this->SendDebug('UNIFIPEV', "Unbekannter Event-Typ: $type", 0);
				return; // Unbekannter Event-Typ
			}

			if (empty($deviceID)) {
				$this->SendDebug('UNIFIPEV', "Event ohne deviceID empfangen", 0);
				return; // Event ohne deviceID
			}

			$this->updateSmartDetectSelectionStates($deviceID, $activeEvents);
			$this->updateStandardEventSelectionStates($deviceID, $activeEvents);
			

			$globalActive=false;
			foreach ($activeEvents as $storedEvent) {
				foreach ($storedEvent as $details) {
					if ($details['type'] === $type) {
						$globalActive = true;
						break 2; // Bricht beide Schleifen ab, sobald ein Treffer gefunden wurde
					}
				}
			}			
			if( $type === 'smartDetectZone' && $this->ReadPropertyBoolean('smartGlobal')) {
				$this->SetValue('smartGlobal',$globalActive);
			}
			if ( $type === 'motion' && $this->ReadPropertyBoolean('motionGlobal')) {
				$this->SetValue('motionGlobal',$globalActive);
			}
			if ( $type === 'sensorMotion' && $this->ReadPropertyBoolean('sensorGlobal')) {
				$this->SetValue('sensorGlobal',$globalActive);
			}
			if ( $type === 'smartDetectLine' && $this->ReadPropertyBoolean('lineGlobal')) {
				$this->SetValue('lineGlobal',$globalActive);
			}
			if ( $type === 'smartAudioDetect' && $this->ReadPropertyBoolean('smartAudioGlobal')) {
				$this->SetValue('smartAudioGlobal',$globalActive);
			}
			if ( $type === 'ring' && $this->ReadPropertyBoolean('ringGlobal')) {
				$this->SetValue('ringGlobal',$globalActive);
			}
			if ( $type === 'sensorExtremeValues' && $this->ReadPropertyBoolean('sensorExtremeValuesGlobal')) {
				$this->SetValue('sensorExtremeValuesGlobal',$globalActive);
			}
			if ( $type === 'sensorWaterLeak' && $this->ReadPropertyBoolean('sensorWaterLeakGlobal')) {
				$this->SetValue('sensorWaterLeakGlobal',$globalActive);
			}
			if ( $type === 'sensorTamper' && $this->ReadPropertyBoolean('sensorTamperGlobal')) {
				$this->SetValue('sensorTamperGlobal',$globalActive);
			}
			if ( $type === 'sensorBatteryLow' && $this->ReadPropertyBoolean('sensorBatteryLowGlobal')) {
				$this->SetValue('sensorBatteryLowGlobal',$globalActive);
			}
			if ( $type === 'sensorAlarm' && $this->ReadPropertyBoolean('sensorAlarmGlobal')) {
				$this->SetValue('sensorAlarmGlobal',$globalActive);
			}
			if ( $type === 'sensorOpened' && $this->ReadPropertyBoolean('sensorOpenedGlobal')) {
				$this->SetValue('sensorOpenedGlobal',$globalActive);
			}
			if ( $type === 'sensorClosed' && $this->ReadPropertyBoolean('sensorClosedGlobal')) {
				$this->SetValue('sensorClosedGlobal',$globalActive);
			}
			if ( $type === 'lightMotion' && $this->ReadPropertyBoolean('lightMotionGlobal')) {
				$this->SetValue('lightMotionGlobal',$globalActive);
			}
			if ( $type === 'smartDetectLoiterZone' && $this->ReadPropertyBoolean('smartDetectLoiterZoneGlobal')) {
				$this->SetValue('smartDetectLoiterZoneGlobal',$globalActive);
			}

		}

		public function GetConfigurationForParent():string
		{			
			$parent = IPS_GetInstance($this->InstanceID)['ConnectionID'];
			$ip = $this->ReadPropertyString('ServerAddress');
			$apiKey = $this->ReadPropertyString('APIKey');
			$status=false;
			if (!empty($ip) && !empty($apiKey)) {
				$status=true;
			}
			$jsonArray= [
				'URL'               => 'wss://'. ($ip ? $ip : self::DEFAULT_WS_URL).'/proxy/protect/integration/v1/subscribe/events/',
				'VerifyCertificate' => false,
				'Type'              => 0,
				'Headers'			=> json_encode([
					['Name' => 'X-API-KEY', 'Value' => $apiKey]
				]),
				'Active'		   => $status
			];
			return json_encode($jsonArray);			
		}


		public function getApiData(string $endpoint = ''): array {
			$maxRetries = 5;
			$retry = 0;
			do {
				if (!IPS_SemaphoreEnter("UnifiProtectAPI", 50)) {
					$this->SendDebug("UNIFIPEV", "Semaphore Timeout - Request abgebrochen", 0);
					return [];
				}
				try {
					$starttime = microtime(true);
					$ServerAddress = $this->ReadPropertyString('ServerAddress');
					$APIKey = $this->ReadPropertyString('APIKey');
					$responseHeaders = [];
					$ch = curl_init();
					curl_setopt($ch, CURLOPT_URL, 'https://' . $ServerAddress . '/proxy/protect/integration/v1' . $endpoint);
					curl_setopt($ch, CURLOPT_HTTPGET, true);
					curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
					curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
					curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, false);
					curl_setopt($ch, CURLOPT_HTTPHEADER, ['X-API-KEY:' . $APIKey]);
					curl_setopt($ch, CURLOPT_SSLVERSION, 'CURL_SSLVERSION_TLSv1');
					curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 5);
					curl_setopt($ch, CURLOPT_TIMEOUT, 10);
					curl_setopt($ch, CURLOPT_HEADERFUNCTION, static function ($chCurl, $header) use (&$responseHeaders) {
						$len = strlen($header);
						$parts = explode(':', $header, 2);
						if (count($parts) === 2) {
							$responseHeaders[strtolower(trim($parts[0]))] = trim($parts[1]);
						}
						return $len;
					});
					$RawData = curl_exec($ch);
					$curl_error = curl_error($ch);
					$httpCode = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
					curl_close($ch);

					$this->SendDebug("UNIFIPEV", "API Endpoint: " . $RawData, 0);

					if ($RawData === false) {
						$this->SendDebug("UNIFIPEV", "Curl error: " . $curl_error, 0);
						$this->SetStatus(201);
						return [];
					}

					if ($httpCode === 429) {
						$retryAfterHeader = $responseHeaders['retry-after'] ?? '';
						$retryAfter = is_numeric($retryAfterHeader) ? max(0.5, (float)$retryAfterHeader) : 0.5;
						$this->SendDebug("UNIFIPEV", "Rate Limit erreicht, warte " . $retryAfter . "s", 0);
						$retry++;
						usleep((int)($retryAfter * 1_000_000));
						continue;
					}

					$JSONData = json_decode($RawData, true);
					if (isset($JSONData['statusCode']) && $JSONData['statusCode'] !== 200) {
						$this->SendDebug("UNIFIPEV", "Curl error: " . $JSONData['statusCode'], 0);
						$this->SetStatus($JSONData['statusCode']);
					}

					$elapsed = microtime(true) - $starttime;
					if ($elapsed < 0.05) {
						usleep((int)((0.05 - $elapsed) * 1_000_000));
					}
					return $JSONData;
				} finally {
					IPS_SemaphoreLeave("UnifiProtectAPI");
				}
			} while ($retry < $maxRetries);

			return [];
		}
		public function GetConfigurationForm():string{
			$arrayStatus = array();
			$arrayStatus[] = array( 'code' => 102, 'icon' => 'active', 'caption' => $this->Translate('Instance is active') );
			$arrayStatus[] = array( 'code' => 104, 'icon' => 'inactive', 'caption' => $this->Translate('Instance is inactive') );
			$arrayStatus[] = array( 'code' => 201, 'icon' => 'inactive', 'caption' => $this->Translate('API Error') );
			$arrayStatus[] = array( 'code' => 203, 'icon' => 'inactive', 'caption' => $this->Translate('Wrong WebSocket Client connected (expected /subscribe/events) - Gateway and Events each need their own WS Client') );


			$arrayElements = array();
			$arrayElements[] = array( 'type' => 'Label','bold' => true, 'label' => $this->Translate('UniFi Protect Events')); 
			$arrayElements[] = array( 'type' => 'Label', 'label' => $this->Translate('Please create API Key under "UniFi Network > Settings > Control Plane > Integrations"'));
			$arrayElements[] = array( 'type' => 'ValidationTextBox', 'name' => 'ServerAddress', 'caption' => $this->Translate('Unifi Protect Host IP'), 'validate' => "^(([a-zA-Z0-9\\.\\-\\_]+(\\.[a-zA-Z]{2,3})+)|(\\b(?:(?:25[0-5]|2[0-4][0-9]|[01]?[0-9][0-9]?)\\.){3}(?:25[0-5]|2[0-4][0-9]|[01]?[0-9][0-9]?)\\b))$" );
			$arrayElements[] = array( 'type' => 'ValidationTextBox', 'name' => 'APIKey', 'caption' => $this->Translate('APIKey') );
			$arrayElements[] = array( 'type' => 'ValidationTextBox', 'name' => 'TileName', 'caption' => $this->Translate('Tile display name (optional)') );
			$arrayElements[] = array( 'type' => 'NumberSpinner', 'name' => 'EventTimeout', 'suffix' => 's', 'caption' => $this->Translate('Auto-end events without end message after (s) -> 0=Off') );

			unset($arrayOptions);#Variable for Global 
			$arrayElements[] = array('type' => 'Label', 'bold' => true, 'label' => $this->Translate('Variable for global events'));
			$arrayOptions[] = array( 'type' => 'CheckBox', 'name' => 'smartGlobal', 'width' => '220px','caption' => $this->Translate('Smart Detection') );
			$arrayOptions[] = array( 'type' => 'CheckBox', 'name' => 'motionGlobal', 'width' => '220px','caption' => $this->Translate('Motion Detections') );
			$arrayOptions[] = array( 'type' => 'CheckBox', 'name' => 'sensorGlobal', 'width' => '220px','caption' => $this->Translate('Sensor Motion Detections') );
			$arrayOptions[] = array( 'type' => 'CheckBox', 'name' => 'lineGlobal', 'width' => '220px','caption' => $this->Translate('Line Events') );
			$arrayOptions[] = array( 'type' => 'CheckBox', 'name' => 'smartAudioGlobal', 'width' => '220px','caption' => $this->Translate('Smart Audio Detections') );
			$arrayOptions[] = array( 'type' => 'CheckBox', 'name' => 'ringGlobal', 'width' => '220px','caption' => $this->Translate('Ring Events') );
			$arrayOptions[] = array( 'type' => 'CheckBox', 'name' => 'sensorExtremeValuesGlobal', 'width' => '220px','caption' => $this->Translate('Sensor Extreme Values Events') );
			$arrayOptions[] = array( 'type' => 'CheckBox', 'name' => 'sensorWaterLeakGlobal', 'width' => '220px','caption' => $this->Translate('Sensor Water Leak Events') );
			$arrayOptions[] = array( 'type' => 'CheckBox', 'name' => 'sensorTamperGlobal', 'width' => '220px','caption' => $this->Translate('Sensor Tamper Events') );
			$arrayOptions[] = array( 'type' => 'CheckBox', 'name' => 'sensorBatteryLowGlobal', 'width' => '220px','caption' => $this->Translate('Sensor Battery Low Events') );
			$arrayOptions[] = array( 'type' => 'CheckBox', 'name' => 'sensorAlarmGlobal', 'width' => '220px','caption' => $this->Translate('Sensor Alarm Events') );
			$arrayOptions[] = array( 'type' => 'CheckBox', 'name' => 'sensorOpenedGlobal', 'width' => '220px','caption' => $this->Translate('Sensor Opened Events') );
			$arrayOptions[] = array( 'type' => 'CheckBox', 'name' => 'sensorClosedGlobal', 'width' => '220px','caption' => $this->Translate('Sensor Closed Events') );
			$arrayOptions[] = array( 'type' => 'CheckBox', 'name' => 'lightMotionGlobal', 'width' => '220px','caption' => $this->Translate('Light Motion Events') );
			$arrayOptions[] = array( 'type' => 'CheckBox', 'name' => 'smartDetectLoiterZoneGlobal', 'width' => '220px','caption' => $this->Translate('Smart Detect Loiter Zone Events') );
			$chunkSize = (int)ceil(count($arrayOptions) / 3);
			foreach (array_chunk($arrayOptions, $chunkSize) as $optionRow) {
				$arrayElements[] = array( 'type' => 'RowLayout',  'items' => $optionRow );
			}

			$arrayElements[] = array('type' => 'Label', 'bold' => true, 'label' => $this->Translate('License plates and faces'));
			$arrayElements[] = array( 'type' => 'RowLayout', 'items' => array(
				array( 'type' => 'CheckBox', 'name' => 'detectPlates', 'width' => '220px', 'caption' => $this->Translate('Detected license plates') ),
				array( 'type' => 'CheckBox', 'name' => 'detectFaces', 'width' => '220px', 'caption' => $this->Translate('Detected faces') ),
				array( 'type' => 'CheckBox', 'name' => 'detectDetails', 'caption' => $this->Translate('Read plate text and names via unofficial API') )
			));
			$arrayElements[] = array('type' => 'Label', 'label' => $this->Translate($this->detectionDetailsAvailable()
				? 'Unofficial API is active in the gateway: plate text and names are read.'
				: 'Unofficial API is not active in the gateway: only the fact and the camera of a detection are reported, without plate text or name.'));

			$eventList = $this->getEventConfiguratorValues();
			$this->SendDebug('UNIFIPEV', 'Device Event List: ' . json_encode($eventList), 0);
			$arrayElements[] = array('type' => 'Label', 'bold' => true, 'label' => $this->Translate('Device event variables'));
			if (!empty($eventList)) {
				$arrayElements[] = array(
					'type' => 'List',
					'name' => 'SmartDetectSelections',
					'rowCount' => 12,
					'add' => false,
					'delete' => false,
					'loadValuesFromConfiguration' => false,
					'columns' => array(
						array('caption' => $this->Translate('Device'), 'name' => 'CameraName', 'width' => '180px', 'save' => true),
						array('caption' => $this->Translate('Device ID'), 'name' => 'CameraID', 'width' => '200px', 'save' => true),
						array('caption' => $this->Translate('Category'), 'name' => 'Category', 'width' => '120px', 'save' => true),
						array('caption' => $this->Translate('Event / type'), 'name' => 'DetectType', 'width' => '200px', 'save' => true),
						array('caption' => 'Mode', 'name' => 'Mode', 'visible' => false, 'save' => true),
						array('caption' => 'Normalized type', 'name' => 'NormalizedType', 'visible' => false, 'save' => true),
						array('caption' => $this->Translate('Variable ident'), 'name' => 'Ident', 'width' => '200px', 'visible' => false, 'save' => true),
						array('caption' => $this->Translate('Create variable'), 'name' => 'Enabled', 'width' => '140px', 'edit' => array('type' => 'CheckBox'), 'save' => true)
					),
					'values' => $eventList					
				);
				$this->SendDebug('UNIFIPEV', 'Device Event List: ' . json_encode($eventList), 0);
			} else {
				$arrayElements[] = array('type' => 'Label', 'label' => $this->Translate('No compatible devices found or API connection failed.'));
			}

		

			$arrayActions = array();
			unset($arrayOptions);			
			return JSON_encode( array( 'status' => $arrayStatus, 'elements' => $arrayElements, 'actions' => $arrayActions ) );
	    }


		private function getEventConfiguratorValues(): array
		{
			$values = array_merge(
				$this->getStandardEventConfiguratorValues(),
				$this->getSmartDetectConfiguratorValues()
			);
			usort($values, static function (array $a, array $b): int {
				$nameCompare = strcasecmp((string)($a['CameraName'] ?? ''), (string)($b['CameraName'] ?? ''));
				if ($nameCompare !== 0) {
					return $nameCompare;
				}
				return strcasecmp((string)($a['DetectType'] ?? ''), (string)($b['DetectType'] ?? ''));
			});
			return $values;
		}

		private function getStandardEventConfiguratorValues(): array
		{
			$selectionIndex = $this->getSelectionIndex();
			$rows = array();
			foreach ($this->getCameraList() as $camera) {
				$cameraID = (string)($camera['id'] ?? '');
				if ($cameraID === '') {
					continue;
				}
				$cameraName = (string)($camera['name'] ?? $cameraID);
				$rows[] = $this->buildEventSelectionRow($selectionIndex, $cameraName, $cameraID, 'camera', 'cameraMotionEvent');
				$rows[] = $this->buildEventSelectionRow($selectionIndex, $cameraName, $cameraID, 'camera', 'smartDetectLineEvent');
				$hasSpeaker = (bool)($camera['featureFlags']['hasSpeaker'] ?? $camera['hasSpeaker'] ?? false);
				$hasMic = (bool)($camera['featureFlags']['hasMic'] ?? $camera['hasMic'] ?? false);
				if ($hasSpeaker && $hasMic) {
					$rows[] = $this->buildEventSelectionRow($selectionIndex, $cameraName, $cameraID, 'camera', 'ringEvent');
				}
			}
			foreach ($this->getLights() as $light) {
				$lightID = (string)($light['id'] ?? '');
				if ($lightID === '') {
					continue;
				}
				$lightName = (string)($light['name'] ?? $lightID);
				$rows[] = $this->buildEventSelectionRow($selectionIndex, $lightName, $lightID, 'light', 'lightMotionEvent');
			}
			$sensorEvents = ['sensorExtremeValueEvent', 'sensorWaterLeakEvent', 'sensorTamperEvent', 'sensorBatteryLowEvent', 'sensorAlarmEvent', 'sensorOpenEvent', 'sensorClosedEvent', 'sensorSmokeTestEvent', 'sensorMotionEvent'];
			foreach ($this->getSensors() as $sensor) {
				$sensorID = (string)($sensor['id'] ?? '');
				if ($sensorID === '') {
					continue;
				}
				$sensorName = (string)($sensor['name'] ?? $sensorID);
				foreach ($sensorEvents as $eventType) {
					$rows[] = $this->buildEventSelectionRow($selectionIndex, $sensorName, $sensorID, 'sensor', $eventType);
				}
			}
			return array_values(array_filter($rows));
		}

		private function buildEventSelectionRow(array $selectionIndex, string $deviceName, string $deviceID, string $category, string $eventType): array
		{
			$ident = $this->buildEventVariableIdent($deviceID, $eventType);
			return array(
				'CameraName' => $deviceName,
				'CameraID' => $deviceID,
				'Category' => $category,
				'DetectType' => $eventType,
				'NormalizedType' => $this->normalizeEventType($eventType),
				'Mode' => 'event',
				'Ident' => $ident,
				'Enabled' => isset($selectionIndex[$ident]) ? (bool)($selectionIndex[$ident]['Enabled'] ?? false) : false
			);
		}

		private function getSmartDetectConfiguratorValues(): array
		{
			$storedSelections = $this->getSelectionIndex();
			$cameras = $this->getCameraList();
			$values = array();
			foreach ($cameras as $camera) {
				$cameraID = (string)($camera['id'] ?? '');
				if ($cameraID === '') {
					continue;
				}
				$cameraName = (string)($camera['name'] ?? $cameraID);
				$smartSettings = $camera['smartDetectSettings'] ?? array();
				$objectTypes = $this->normalizeSmartDetectTypes($smartSettings['objectTypes'] ?? array());
				$audioTypes = $this->normalizeSmartDetectTypes($smartSettings['audioTypes'] ?? array());
				foreach ($objectTypes as $type) {
					$ident = $this->buildSmartDetectTypeIdent($cameraID, 'object', $type);
					$values[] = array(
						'CameraName' => $cameraName,
						'CameraID' => $cameraID,
						'Category' => 'smart-object',
						'DetectType' => $type,
						'NormalizedType' => strtolower($type),
						'Mode' => 'smart',
						'Ident' => $ident,
						'Enabled' => isset($storedSelections[$ident]) ? (bool)($storedSelections[$ident]['Enabled'] ?? false) : false
					);
				}
				foreach ($audioTypes as $type) {
					$ident = $this->buildSmartDetectTypeIdent($cameraID, 'audio', $type);
					$values[] = array(
						'CameraName' => $cameraName,
						'CameraID' => $cameraID,
						'Category' => 'smart-audio',
						'DetectType' => $type,
						'NormalizedType' => strtolower($type),
						'Mode' => 'smart',
						'Ident' => $ident,
						'Enabled' => isset($storedSelections[$ident]) ? (bool)($storedSelections[$ident]['Enabled'] ?? false) : false
					);
				}
			}
			return $values;
		}

		private function getSelectionIndex(): array
		{
			$stored = json_decode($this->ReadPropertyString('SmartDetectSelections'), true);
			if (!is_array($stored)) {
				return array();
			}
			$indexed = array();
			foreach ($stored as $row) {
				if (!is_array($row) || !isset($row['Ident'])) {
					continue;
				}
				$indexed[(string)$row['Ident']] = $row;
			}
			return $indexed;
		}

		private function getCameraList(): array
		{
			$response = $this->getApiData('/cameras');
			if (isset($response['cameras']) && is_array($response['cameras'])) {
				$response = $response['cameras'];
			}
			if (!is_array($response)) {
				return array();
			}
			return array_values(array_filter($response, static function ($camera): bool {
				return is_array($camera) && isset($camera['id']);
			}));
		}

		private function getLights(): array
		{
			$response = $this->getApiData('/lights');
			if (isset($response['lights']) && is_array($response['lights'])) {
				$response = $response['lights'];
			}
			if (!is_array($response)) {
				return array();
			}
			return array_values(array_filter($response, static function ($light): bool {
				return is_array($light) && isset($light['id']);
			}));
		}

		private function getSensors(): array
		{
			$response = $this->getApiData('/sensors');
			if (isset($response['sensors']) && is_array($response['sensors'])) {
				$response = $response['sensors'];
			}
			if (!is_array($response)) {
				return array();
			}
			return array_values(array_filter($response, static function ($sensor): bool {
				return is_array($sensor) && isset($sensor['id']);
			}));
		}

		private function normalizeSmartDetectTypes(array $types): array
		{
			$normalized = array();
			foreach ($types as $type) {
				if (!is_string($type) || $type === '') {
					continue;
				}
				$normalized[] = $type;
			}
			return array_values(array_unique($normalized));
		}

		private function buildSmartDetectTypeIdent(string $cameraID, string $category, string $type): string
		{
			$slug = strtolower(preg_replace('/[^a-zA-Z0-9]/', '', $type));
			return 'SmartDetect_' . $category . '_' . $cameraID . '_' . $slug;
		}

		private function buildEventVariableIdent(string $deviceID, string $eventType): string
		{
			$slug = strtolower(preg_replace('/[^a-zA-Z0-9]/', '', $eventType));
			return 'EventVar_' . $deviceID . '_' . $slug;
		}

		private function synchronizeConfiguredVariables(): void
		{
			$rows = json_decode($this->ReadPropertyString('SmartDetectSelections'), true);
			if (!is_array($rows)) {
				$rows = array();
			}
			$validIdents = array();
			foreach ($rows as $row) {
				if (!is_array($row)) {
					continue;
				}
				$ident = (string)($row['Ident'] ?? '');
				if ($ident === '') {
					continue;
				}
				$enabled = (bool)($row['Enabled'] ?? false);
				if (!$enabled) {
					$this->MaintainVariable($ident, '', 0, '', 0, 0);
					continue;
				}
				$validIdents[] = $ident;
				$deviceName = (string)($row['CameraName'] ?? ($row['CameraID'] ?? ''));
				$detectType = (string)($row['DetectType'] ?? '');
				if ($deviceName === '' || $detectType === '') {
					continue;
				}
				$mode = (string)($row['Mode'] ?? '');
				if ($mode === '' && strpos($ident, 'SmartDetect_') === 0) {
					$mode = 'smart';
				} elseif ($mode === '') {
					$mode = 'event';
				}
				$label = $deviceName . ' - ';
				if ($mode === 'event') {
					$label .= $this->formatEventTypeCaption($detectType) . ' ' . $this->Translate('active');
				} else {
					$label .= $detectType . ' ' . $this->Translate('active');
				}
				$this->MaintainVariable($ident, $label, 0, $this->buildSmartDetectBooleanPresentation(), 0, 1);
				$existingId = @$this->GetIDForIdent($ident);
				if ($existingId === false) {
					$this->SetValue($ident, false);
				}
			}
			$this->cleanupObsoleteConfiguredVariables($validIdents);
		}

		private function formatEventTypeCaption(string $eventType): string
		{
			if ($eventType === '') {
				return '';
			}
			$spaced = preg_replace('/([a-z])([A-Z])/', '$1 $2', $eventType);
			$spaced = preg_replace('/\s+event$/i', '', $spaced ?? '');
			return ucwords(trim((string)$spaced));
		}

		private function cleanupObsoleteConfiguredVariables(array $validIdents): void
		{
			$validLookup = array_flip($validIdents);
			foreach (IPS_GetChildrenIDs($this->InstanceID) as $childID) {
				$object = IPS_GetObject($childID);
				if (($object['ObjectType'] ?? 0) !== 2) {
					continue;
				}
				$ident = (string)($object['ObjectIdent'] ?? '');
				if (strpos($ident, 'SmartDetect_') !== 0 && strpos($ident, 'EventVar_') !== 0) {
					continue;
				}
				if (!isset($validLookup[$ident])) {
					$this->MaintainVariable($ident, '', 0, '', 0, 0);
				}
			}
		}

		private function buildSmartDetectBooleanPresentation(): array
		{
			return array(
				'PRESENTATION' => VARIABLE_PRESENTATION_VALUE_PRESENTATION,
				'ICON' => 'sensor',
				'OPTIONS' => json_encode(array(
					array('Value' => false, 'Caption' => $this->Translate('no motion'), 'IconValue' => 'sensor', 'IconActive' => true, 'ColorActive' => true, 'ColorValue' => 16077123),
					array('Value' => true, 'Caption' => $this->Translate('motion detected'), 'IconValue' => 'sensor-on', 'IconActive' => true, 'ColorActive' => true, 'ColorValue' => 1692672)
				), JSON_UNESCAPED_SLASHES)
			);
		}

		private function updateSmartDetectSelectionStates(string $deviceID, array $activeEvents): void
		{
			$selectionMap = $this->getEnabledSmartDetectSelectionMap();
			if (!isset($selectionMap[$deviceID])) {
				return;
			}
			$activeTypes = $this->extractActiveSmartDetectTypes($activeEvents, $deviceID);
			foreach ($selectionMap[$deviceID] as $type => $ident) {
				if (@$this->GetIDForIdent($ident) === false) {
					continue;
				}
				$this->SetValue($ident, in_array($type, $activeTypes, true));
			}
		}

		private function updateStandardEventSelectionStates(string $deviceID, array $activeEvents): void
		{
			$selectionMap = $this->getEnabledStandardEventSelectionMap();
			if (!isset($selectionMap[$deviceID])) {
				return;
			}
			$activeTypes = $this->extractActiveStandardEventTypes($activeEvents, $deviceID);
			foreach ($selectionMap[$deviceID] as $type => $ident) {
				if (@$this->GetIDForIdent($ident) === false) {
					continue;
				}
				$this->SetValue($ident, in_array($type, $activeTypes, true));
			}
		}

		private function getEnabledSmartDetectSelectionMap(): array
		{
			$rows = json_decode($this->ReadPropertyString('SmartDetectSelections'), true);
			if (!is_array($rows)) {
				return array();
			}
			$map = array();
			foreach ($rows as $row) {
				if (!is_array($row)) {
					continue;
				}
				if (!(bool)($row['Enabled'] ?? false)) {
					continue;
				}
				$ident = (string)($row['Ident'] ?? '');
				$mode = (string)($row['Mode'] ?? '');
				if ($ident === '') {
					continue;
				}
				if ($mode === 'event' || ($mode === '' && strpos($ident, 'SmartDetect_') !== 0)) {
					continue;
				}
				$cameraID = (string)($row['CameraID'] ?? '');
				$detectType = strtolower((string)($row['DetectType'] ?? ''));
				if ($cameraID === '' || $detectType === '') {
					continue;
				}
				if (!isset($map[$cameraID])) {
					$map[$cameraID] = array();
				}
				$map[$cameraID][$detectType] = $ident;
			}
			return $map;
		}

		private function getEnabledStandardEventSelectionMap(): array
		{
			$rows = json_decode($this->ReadPropertyString('SmartDetectSelections'), true);
			if (!is_array($rows)) {
				return array();
			}
			$map = array();
			foreach ($rows as $row) {
				if (!is_array($row)) {
					continue;
				}
				if (!(bool)($row['Enabled'] ?? false)) {
					continue;
				}
				$ident = (string)($row['Ident'] ?? '');
				$mode = (string)($row['Mode'] ?? '');
				if ($ident === '') {
					continue;
				}
				if ($mode !== 'event' && strpos($ident, 'EventVar_') !== 0) {
					continue;
				}
				$deviceID = (string)($row['CameraID'] ?? '');
				$normalizedType = (string)($row['NormalizedType'] ?? '');
				if ($normalizedType === '') {
					$normalizedType = $this->normalizeEventType((string)($row['DetectType'] ?? ''));
				}
				if ($deviceID === '' || $normalizedType === '') {
					continue;
				}
				if (!isset($map[$deviceID])) {
					$map[$deviceID] = array();
				}
				$map[$deviceID][$normalizedType] = $ident;
			}
			return $map;
		}

		private function extractActiveSmartDetectTypes(array $activeEvents, string $deviceID): array
		{
			$activeTypes = array();
			foreach ($activeEvents as $storedEvent) {
				if (!is_array($storedEvent)) {
					continue;
				}
				foreach ($storedEvent as $details) {
					if (!is_array($details)) {
						continue;
					}
					if (($details['deviceID'] ?? '') !== $deviceID) {
						continue;
					}
					$types = $details['smartDetectTypes'] ?? array();
					if (is_string($types)) {
						$types = array($types);
					}
					if (!is_array($types)) {
						continue;
					}
					foreach ($types as $type) {
						if (!is_string($type) || $type === '') {
							continue;
						}
						$activeTypes[] = strtolower($type);
					}
				}
			}
			return array_values(array_unique($activeTypes));
		}

		private function extractActiveStandardEventTypes(array $activeEvents, string $deviceID): array
		{
			$activeTypes = array();
			foreach ($activeEvents as $storedEvent) {
				if (!is_array($storedEvent)) {
					continue;
				}
				foreach ($storedEvent as $details) {
					if (!is_array($details)) {
						continue;
					}
					if (($details['deviceID'] ?? '') !== $deviceID) {
						continue;
					}
					$type = (string)($details['type'] ?? '');
					if ($type === '') {
						continue;
					}
					$activeTypes[] = $type;
				}
			}
			return array_values(array_unique($activeTypes));
		}

		private function readActiveEvents(): array
		{
			$activeEvents = json_decode($this->GetBuffer('activeEvents'), true);
			return is_array($activeEvents) ? $activeEvents : [];
		}

		/**
		 * Prueft, ob der verbundene WS Client zur Event-Subscription dieser Instanz gehoert.
		 * Beim Anlegen verbindet Symcon neue Instanzen automatisch mit einem bereits vorhandenen
		 * WS Client - Gateway und Events koennen so faelschlich am selben Client landen und
		 * eine der beiden Instanzen funktioniert dann nicht.
		 */
		private function checkWsParent(): bool
		{
			$parentID = IPS_GetInstance($this->InstanceID)['ConnectionID'];
			if ($parentID <= 0) {
				return true;
			}
			$config = json_decode((string)@IPS_GetConfiguration($parentID), true);
			$url = (string)($config['URL'] ?? '');
			if ($url === '') {
				return true; // WS Client noch unkonfiguriert
			}
			return strpos($url, '/subscribe/events') !== false;
		}

		/**
		 * Entfernt Events, deren Endemeldung ausgeblieben ist (z.B. Controller-Update oder
		 * WebSocket-Abriss waehrend eines laufenden Events), nach Ablauf von 'EventTimeout'
		 * und setzt Variablen und Kachel auf den bereinigten Stand. Laeuft per Timer jede Minute.
		 */
		public function cleanupEvents(): void
		{
			// Minuten-Timer mitnutzen: Parent-Zuordnung regelmaessig nachpruefen,
			// damit der Status auch nach spaeteren Umkonfigurationen stimmt
			$status = IPS_GetInstance($this->InstanceID)['InstanceStatus'];
			if (!$this->checkWsParent()) {
				if ($status == 102) {
					$this->SetStatus(203);
				}
			} elseif ($status == 203) {
				$this->SetStatus(102);
			}
			$timeout = $this->ReadPropertyInteger('EventTimeout');
			if ($timeout <= 0) {
				return;
			}
			$activeEvents = $this->readActiveEvents();
			if ($activeEvents === []) {
				return;
			}
			$limit = (time() - $timeout) * 1000; // 'Start' ist in Millisekunden
			$remaining = [];
			$removed = 0;
			foreach ($activeEvents as $storedEvent) {
				if (!is_array($storedEvent)) {
					$removed++;
					continue;
				}
				$expired = false;
				foreach ($storedEvent as $details) {
					if ((int)(is_array($details) ? ($details['Start'] ?? 0) : 0) < $limit) {
						$expired = true;
					}
				}
				if ($expired) {
					$removed++;
				} else {
					$remaining[] = $storedEvent;
				}
			}
			if ($removed === 0) {
				return;
			}
			$this->SetBuffer('activeEvents', json_encode($remaining));
			$this->SendDebug('UNIFIPEV', 'Cleanup: ' . $removed . ' abgelaufene(s) Event(s) ohne Endemeldung entfernt, verbleibend: ' . count($remaining), 0);
			$this->syncEventVariables($remaining);
			$this->TileUpdate($this->TileFromEvents($remaining));
		}

		// Setzt alle aktivierten Event-Variablen (global und je Geraet) passend zur Event-Liste -
		// die gemeinsame Quelle fuer Variablen UND Kachel, damit beide immer dasselbe zeigen.
		private function syncEventVariables(array $activeEvents): void
		{
			$globalMap = [
				'motionGlobal' => 'motion', 'smartGlobal' => 'smartDetectZone', 'sensorGlobal' => 'sensorMotion',
				'lineGlobal' => 'smartDetectLine', 'smartAudioGlobal' => 'smartAudioDetect', 'ringGlobal' => 'ring',
				'sensorExtremeValuesGlobal' => 'sensorExtremeValues', 'sensorWaterLeakGlobal' => 'sensorWaterLeak',
				'sensorTamperGlobal' => 'sensorTamper', 'sensorBatteryLowGlobal' => 'sensorBatteryLow',
				'sensorAlarmGlobal' => 'sensorAlarm', 'sensorOpenedGlobal' => 'sensorOpened',
				'sensorClosedGlobal' => 'sensorClosed', 'lightMotionGlobal' => 'lightMotion',
				'smartDetectLoiterZoneGlobal' => 'smartDetectLoiterZone'
			];
			$activeTypes = [];
			foreach ($activeEvents as $storedEvent) {
				if (!is_array($storedEvent)) {
					continue;
				}
				foreach ($storedEvent as $details) {
					if (is_array($details) && isset($details['type'])) {
						$activeTypes[] = (string)$details['type'];
					}
				}
			}
			foreach ($globalMap as $property => $type) {
				if ($this->ReadPropertyBoolean($property) && @$this->GetIDForIdent($property) !== false) {
					$this->SetValue($property, in_array($type, $activeTypes, true));
				}
			}
			foreach (array_keys($this->getEnabledSmartDetectSelectionMap() + $this->getEnabledStandardEventSelectionMap()) as $deviceID) {
				$this->updateSmartDetectSelectionStates((string)$deviceID, $activeEvents);
				$this->updateStandardEventSelectionStates((string)$deviceID, $activeEvents);
			}
		}

		// ------------------------------------------------------------------------------------
		// Erkannte Kennzeichen und Gesichter
		//
		// Die offizielle API meldet im Ereignis nur den Typ ("licensePlate" / "face" in
		// smartDetectTypes). Daraus entsteht sofort ein Eintrag ohne Text. Ist die inoffizielle
		// API im Gateway aktiv, wird der Text (Kennzeichen bzw. Name) nachgeladen: Protect traegt
		// ihn erst einige Sekunden nach Ereignisbeginn ein (gemessen 2 bis 90 s), daher wird
		// waehrend des Ereignisses alle 5 s und einmal nach dessen Ende gefragt.
		// Ohne inoffizielle API bleibt es beim Eintrag ohne Text - alles Uebrige laeuft unveraendert.
		// Kennzeichen und Namen sind personenbezogen: sie werden nie ins Debug geschrieben.
		// ------------------------------------------------------------------------------------

		private const GATEWAY_MODULE_ID = '{3F49B3E6-093C-40FA-661C-3D31BE37AEA3}';
		private const DETECT_KINDS = ['licensePlate' => 'plate', 'face' => 'face'];
		private const DETECT_HISTORY = 5;   // Eintraege in Kachel und Attribut
		private const DETECT_MAX_TRIES = 36; // 36 x 5 s = 3 min je Ereignis

		private function detectionKindEnabled(string $kind): bool
		{
			return $this->ReadPropertyBoolean($kind === 'plate' ? 'detectPlates' : 'detectFaces');
		}

		private function maintainDetectionVariables(): void
		{
			$text = ['PRESENTATION' => VARIABLE_PRESENTATION_VALUE_PRESENTATION];
			$plates = $this->ReadPropertyBoolean('detectPlates');
			$faces = $this->ReadPropertyBoolean('detectFaces');
			$this->MaintainVariable('PlateLast', $this->Translate('Last license plate'), 3, $text + ['ICON' => 'car'], 0, $plates);
			$this->MaintainVariable('PlateCamera', $this->Translate('License plate camera'), 3, $text + ['ICON' => 'cctv'], 0, $plates);
			$this->MaintainVariable('PlateKnown', $this->Translate('License plate known'), 0, $text + ['ICON' => 'circle-check'], 0, $plates);
			$this->MaintainVariable('FaceLast', $this->Translate('Last person'), 3, $text + ['ICON' => 'user'], 0, $faces);
			$this->MaintainVariable('FaceCamera', $this->Translate('Person camera'), 3, $text + ['ICON' => 'cctv'], 0, $faces);
			$this->MaintainVariable('FaceKnown', $this->Translate('Person known'), 0, $text + ['ICON' => 'circle-check'], 0, $faces);
			// Abgeschaltete Arten nicht weiter aufbewahren (personenbezogene Daten)
			$list = $this->readDetections();
			$kept = array_values(array_filter($list, function (array $entry): bool {
				return $this->detectionKindEnabled((string)$entry['kind']);
			}));
			if (count($kept) !== count($list)) {
				$this->WriteAttributeString('Detections', json_encode($kept));
			}
			if (!$plates && !$faces) {
				$this->SetBuffer('DetectPending', '');
				$this->SetTimerInterval('Fetch Detections', 0);
			}
		}

		private function readDetections(): array
		{
			$list = json_decode($this->ReadAttributeString('Detections'), true);
			if (!is_array($list)) {
				return [];
			}
			return array_values(array_filter($list, static function ($entry): bool {
				return is_array($entry) && isset($entry['event'], $entry['kind'], $entry['key'], $entry['text'], $entry['known'], $entry['device'], $entry['time']);
			}));
		}

		private function writeDetections(array $list): void
		{
			// Neueste zuerst, Verlauf kurz halten
			usort($list, static function (array $a, array $b): int {
				return (int)$b['time'] <=> (int)$a['time'];
			});
			$this->WriteAttributeString('Detections', json_encode(array_slice($list, 0, self::DETECT_HISTORY)));
		}

		private function readDetectPending(): array
		{
			$pending = json_decode($this->GetBuffer('DetectPending'), true);
			return is_array($pending) ? $pending : [];
		}

		/**
		 * Gateway mit derselben Controller-Adresse suchen. Die Events-Instanz haengt an ihrem
		 * eigenen WebSocket Client und erreicht das Gateway deshalb nicht ueber den Datenfluss.
		 */
		private function findGateway(): int
		{
			$ids = IPS_GetInstanceListByModuleID(self::GATEWAY_MODULE_ID);
			$own = strtolower(trim($this->ReadPropertyString('ServerAddress')));
			foreach ($ids as $id) {
				if (strtolower(trim((string)@IPS_GetProperty($id, 'ServerAddress'))) === $own) {
					return $id;
				}
			}
			return count($ids) === 1 ? $ids[0] : 0;
		}

		// Werden Kennzeichen/Namen gelesen? Nur wenn gewuenscht und die inoffizielle API im Gateway aktiv ist.
		private function detectionDetailsAvailable(): bool
		{
			if (!$this->ReadPropertyBoolean('detectDetails') || !function_exists('UNIFIPGW_getEventDetections')) {
				return false;
			}
			$gateway = $this->findGateway();
			return $gateway > 0
				&& (bool)@IPS_GetProperty($gateway, 'privApiActive')
				&& (string)@IPS_GetProperty($gateway, 'localUser') !== '';
		}

		private function detectLock(): bool
		{
			return IPS_SemaphoreEnter('UNIFIPEV_Detect_' . $this->InstanceID, 2000);
		}

		private function detectUnlock(): void
		{
			IPS_SemaphoreLeave('UNIFIPEV_Detect_' . $this->InstanceID);
		}

		/**
		 * Aus einem Ereignis der offiziellen API: je gemeldeter Art (Kennzeichen/Gesicht) einmal
		 * pro Ereignis einen Eintrag anlegen und - falls moeglich - das Nachladen des Textes anstossen.
		 */
		private function trackDetections(string $eventID, string $deviceID, array $types, bool $ended, int $startMs): void
		{
			if (!$this->ReadPropertyBoolean('detectPlates') && !$this->ReadPropertyBoolean('detectFaces')) {
				return;
			}
			$kinds = [];
			foreach (self::DETECT_KINDS as $apiType => $kind) {
				if (in_array($apiType, $types, true) && $this->detectionKindEnabled($kind)) {
					$kinds[] = $kind;
				}
			}
			$pending = $this->readDetectPending();
			if ($kinds === [] && !isset($pending[$eventID])) {
				return;
			}
			$details = $this->detectionDetailsAvailable();
			if (!$this->detectLock()) {
				return;
			}
			try {
				$pending = $this->readDetectPending();
				$list = $this->readDetections();
				$listChanged = false;
				foreach ($kinds as $kind) {
					foreach ($list as $entry) {
						if ($entry['event'] === $eventID && $entry['kind'] === $kind) {
							continue 2; // fuer dieses Ereignis schon erfasst
						}
					}
					$list[] = [
						'event' => $eventID, 'kind' => $kind, 'key' => '', 'text' => '', 'known' => false,
						'device' => $deviceID, 'time' => $startMs > 0 ? intdiv($startMs, 1000) : time(),
						// ohne Nachladen sofort melden, sonst erst mit dem Text (oder am Ereignisende)
						'reported' => !$details
					];
					$listChanged = true;
					if ($details) {
						if (!isset($pending[$eventID])) {
							$pending[$eventID] = ['device' => $deviceID, 'tries' => 0, 'ended' => false];
						}
					} else {
						$this->reportDetection($kind, '', false, $deviceID);
					}
					$this->SendDebug('UNIFIPEV', 'Erkennung (' . $kind . ') in Ereignis ' . $eventID . ($details ? ', Text wird nachgeladen' : ', ohne Text (inoffizielle API nicht aktiv)'), 0);
				}
				$wasEmpty = $this->readDetectPending() === [];
				if ($ended && isset($pending[$eventID])) {
					$pending[$eventID]['ended'] = true;
				}
				if ($listChanged) {
					$this->writeDetections($list);
				}
				$this->SetBuffer('DetectPending', $pending === [] ? '' : json_encode($pending));
				if ($pending !== [] && ($wasEmpty || $ended)) {
					// erster Versuch nach 3 s, nach Ereignisende zeitnah die Schlussabfrage
					$this->SetTimerInterval('Fetch Detections', $ended ? 2000 : 3000);
				}
			} finally {
				$this->detectUnlock();
			}
		}

		/**
		 * Timer: Text (Kennzeichen / Name) zu den vorgemerkten Ereignissen ueber das Gateway nachladen.
		 */
		public function fetchDetections(): void
		{
			$this->SetTimerInterval('Fetch Detections', 0);
			$pending = $this->readDetectPending();
			if ($pending === []) {
				return;
			}
			$activeIDs = [];
			foreach ($this->readActiveEvents() as $storedEvent) {
				if (is_array($storedEvent)) {
					foreach (array_keys($storedEvent) as $id) {
						$activeIDs[(string)$id] = true;
					}
				}
			}
			$gateway = $this->detectionDetailsAvailable() ? $this->findGateway() : 0;
			// Abfragen ausserhalb der Sperre: sie koennen dauern und duerfen keine Ereignisse aufhalten
			$results = [];
			foreach ($pending as $eventID => $info) {
				$eventID = (string)$eventID;
				$ended = !empty($info['ended']) || !isset($activeIDs[$eventID]);
				// Solange das Ereignis laeuft nur fragen, wenn noch ein Eintrag ohne Text offen ist
				if (!$ended && !$this->hasOpenDetection($eventID)) {
					continue;
				}
				$result = ['available' => false, 'detections' => []];
				if ($gateway > 0) {
					$answer = @UNIFIPGW_getEventDetections($gateway, $eventID);
					if (is_array($answer)) {
						$result = $answer;
					}
				}
				$results[$eventID] = ['ended' => $ended, 'result' => $result];
			}
			if (!$this->detectLock()) {
				$this->SetTimerInterval('Fetch Detections', 5000);
				return;
			}
			$changed = false;
			try {
				$pending = $this->readDetectPending();
				$list = $this->readDetections();
				foreach ($results as $eventID => $data) {
					if (!isset($pending[$eventID])) {
						continue;
					}
					$available = !empty($data['result']['available']);
					if ($available) {
						$changed = $this->applyDetections($list, (string)$eventID, (string)$pending[$eventID]['device'], (array)($data['result']['detections'] ?? [])) || $changed;
					}
					$pending[$eventID]['tries'] = (int)($pending[$eventID]['tries'] ?? 0) + 1;
					$ended = $data['ended'] || !empty($pending[$eventID]['ended']);
					if ($ended || !$available || $pending[$eventID]['tries'] >= self::DETECT_MAX_TRIES) {
						// Abschluss: Eintraege, zu denen kein Text kam, trotzdem (ohne Text) melden
						foreach ($list as $index => $entry) {
							if ($entry['event'] === (string)$eventID && empty($entry['reported'])) {
								$list[$index]['reported'] = true;
								$this->reportDetection((string)$entry['kind'], '', false, (string)$entry['device']);
								$changed = true;
							}
						}
						unset($pending[$eventID]);
					}
				}
				if ($changed) {
					$this->writeDetections($list);
				}
				$this->SetBuffer('DetectPending', $pending === [] ? '' : json_encode($pending));
				if ($pending !== []) {
					$this->SetTimerInterval('Fetch Detections', 5000);
				}
			} finally {
				$this->detectUnlock();
			}
			if ($changed) {
				$this->TileUpdate($this->TileFromEvents());
			}
		}

		private function hasOpenDetection(string $eventID): bool
		{
			foreach ($this->readDetections() as $entry) {
				if ($entry['event'] === $eventID && $entry['key'] === '') {
					return true;
				}
			}
			return false;
		}

		// Nachgeladene Erkennungen in die Liste uebernehmen. Rueckgabe: Liste geaendert?
		private function applyDetections(array &$list, string $eventID, string $deviceID, array $detections): bool
		{
			$changed = false;
			foreach ($detections as $det) {
				if (!is_array($det) || !isset($det['kind'], $det['text'], $det['key'])) {
					continue;
				}
				$kind = (string)$det['kind'];
				$text = (string)$det['text'];
				$key = (string)$det['key'];
				$known = !empty($det['known']);
				if ($text === '' || $key === '' || !$this->detectionKindEnabled($kind)) {
					continue;
				}
				$placeholder = null;
				foreach ($list as $index => $entry) {
					if ($entry['event'] !== $eventID || $entry['kind'] !== $kind) {
						continue;
					}
					if ($entry['key'] === $key) {
						// bekannte Erkennung: Protect verbessert die Lesung manchmal nachtraeglich
						if ($entry['text'] !== $text || (bool)$entry['known'] !== $known) {
							$list[$index]['text'] = $text;
							$list[$index]['known'] = $known;
							$this->reportDetection($kind, $text, $known, (string)$entry['device']);
							$changed = true;
						}
						continue 2;
					}
					if ($entry['text'] === $text) {
						continue 2; // dasselbe Kennzeichen / dieselbe Person im selben Ereignis erneut
					}
					if ($entry['key'] === '' && $placeholder === null) {
						$placeholder = $index;
					}
				}
				$time = (int)($det['time'] ?? 0) > 0 ? (int)$det['time'] : time();
				if ($placeholder !== null) {
					$list[$placeholder] = array_merge($list[$placeholder], ['key' => $key, 'text' => $text, 'known' => $known, 'time' => $time, 'reported' => true]);
				} else {
					$list[] = ['event' => $eventID, 'kind' => $kind, 'key' => $key, 'text' => $text, 'known' => $known, 'device' => $deviceID, 'time' => $time, 'reported' => true];
				}
				$this->reportDetection($kind, $text, $known, $deviceID);
				$changed = true;
			}
			return $changed;
		}

		// Variablen schreiben. Der Text zuletzt: ein Ausloeser darauf findet Kamera und "bekannt" schon aktuell vor.
		private function reportDetection(string $kind, string $text, bool $known, string $deviceID): void
		{
			$prefix = $kind === 'plate' ? 'Plate' : 'Face';
			if (@$this->GetIDForIdent($prefix . 'Last') === false) {
				return;
			}
			$names = $this->getTileDeviceNameMap();
			$this->SetValue($prefix . 'Camera', $names[$deviceID] ?? $deviceID);
			$this->SetValue($prefix . 'Known', $known);
			$this->SetValue($prefix . 'Last', $text);
		}

		private function TileKind(): string
		{
			return 'events';
		}

		private function TileRefresh(): void
		{
			$this->TileUpdate($this->TileFromEvents());
		}

		// Baut den Kachel-Zustand aus den aktiven Events und den aktivierten globalen Typen.
		private function TileFromEvents(?array $activeEvents = null): array
		{
			if ($activeEvents === null) {
				$activeEvents = json_decode($this->GetBuffer('activeEvents'), true);
				if (!is_array($activeEvents)) {
					$activeEvents = [];
				}
			}
			$names = $this->getTileDeviceNameMap();
			$events = [];
			foreach ($activeEvents as $storedEvent) {
				if (!is_array($storedEvent)) {
					continue;
				}
				foreach ($storedEvent as $details) {
					if (!is_array($details)) {
						continue;
					}
					$deviceID = (string)($details['deviceID'] ?? '');
					$events[] = [
						'type'   => (string)($details['type'] ?? ''),
						'device' => $names[$deviceID] ?? '',
						// Protect liefert Millisekunden
						'start'  => isset($details['Start']) ? intdiv((int)$details['Start'], 1000) : 0
					];
				}
			}
			$globalMap = [
				'motionGlobal' => 'motion', 'smartGlobal' => 'smartDetectZone', 'sensorGlobal' => 'sensorMotion',
				'lineGlobal' => 'smartDetectLine', 'smartAudioGlobal' => 'smartAudioDetect', 'ringGlobal' => 'ring',
				'sensorExtremeValuesGlobal' => 'sensorExtremeValues', 'sensorWaterLeakGlobal' => 'sensorWaterLeak',
				'sensorTamperGlobal' => 'sensorTamper', 'sensorBatteryLowGlobal' => 'sensorBatteryLow',
				'sensorAlarmGlobal' => 'sensorAlarm', 'sensorOpenedGlobal' => 'sensorOpened',
				'sensorClosedGlobal' => 'sensorClosed', 'lightMotionGlobal' => 'lightMotion',
				'smartDetectLoiterZoneGlobal' => 'smartDetectLoiterZone'
			];
			$activeTypes = array_column($events, 'type');
			$globals = [];
			foreach ($globalMap as $property => $type) {
				if ($this->ReadPropertyBoolean($property)) {
					$globals[] = ['type' => $type, 'active' => in_array($type, $activeTypes, true)];
				}
			}
			$state = [
				'name'    => $this->TileDisplayName(),
				'events'  => $events,
				'globals' => $globals
			];
			if ($this->ReadPropertyBoolean('detectPlates') || $this->ReadPropertyBoolean('detectFaces')) {
				$detections = [];
				foreach ($this->readDetections() as $entry) {
					$detections[] = [
						'kind'   => (string)$entry['kind'],
						'text'   => (string)$entry['text'],
						'known'  => (bool)$entry['known'],
						'device' => $names[(string)$entry['device']] ?? '',
						'time'   => (int)$entry['time']
					];
				}
				$state['detections'] = $detections;
			}
			return $state;
		}

		// Geraete-IDs -> Namen aus der konfigurierten Event-Auswahl (fuer die Anzeige in der Kachel)
		private function getTileDeviceNameMap(): array
		{
			$rows = json_decode($this->ReadPropertyString('SmartDetectSelections'), true);
			$map = [];
			if (is_array($rows)) {
				foreach ($rows as $row) {
					if (is_array($row) && isset($row['CameraID'], $row['CameraName'])) {
						$map[(string)$row['CameraID']] = (string)$row['CameraName'];
					}
				}
			}
			return $map;
		}

		private function normalizeEventType(string $type): string
		{
			$lower = strtolower($type);
			$map = array(
				'ringevent' => 'ring',
				'ring' => 'ring',
				'smartdetectlineevent' => 'smartDetectLine',
				'smartdetectline' => 'smartDetectLine',
				'sensorextremevalueevent' => 'sensorExtremeValues',
				'sensorextremevalues' => 'sensorExtremeValues',
				'sensorwaterleakevent' => 'sensorWaterLeak',
				'sensorwaterleak' => 'sensorWaterLeak',
				'sensortamperevent' => 'sensorTamper',
				'sensortamper' => 'sensorTamper',
				'sensorbatterylowevent' => 'sensorBatteryLow',
				'sensorbatterylow' => 'sensorBatteryLow',
				'sensoralarmevent' => 'sensorAlarm',
				'sensoralarm' => 'sensorAlarm',
				'sensoropenevent' => 'sensorOpened',
				'sensoropen' => 'sensorOpened',
				'sensorclosedevent' => 'sensorClosed',
				'sensorclosed' => 'sensorClosed',
				'sensorsmoketestevent' => 'sensorSmokeTest',
				'sensorsmoketest' => 'sensorSmokeTest',
				'sensormotionevent' => 'sensorMotion',
				'sensormotion' => 'sensorMotion',
				'lightmotionevent' => 'lightMotion',
				'lightmotion' => 'lightMotion',
				'cameramotionevent' => 'motion',
				'motionevent' => 'motion'
			);
			return $map[$lower] ?? $type;
		}

	}


	