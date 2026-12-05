<?php

declare(strict_types=1);
	class UnifiProtectGateway extends IPSModuleStrict
	{
		public function Create():void
		{
			//Never delete this line!
			parent::Create();
			$this->RegisterPropertyString( 'ServerAddress', '192.168.178.1' );
			$this->RegisterPropertyString( 'APIKey', '' );
			$this->RegisterPropertyBoolean('applicationVersion', 0);
			$this->RegisterPropertyInteger( 'VersionTimer', 0 );
			$this->RegisterPropertyBoolean( 'privApiActive', false );
			$this->RegisterPropertyString( 'localUser', '' );
			$this->RegisterPropertyString( 'localPassword', '' );

			// true = keine Migration noetig; bei 1.x-Bestandsinstanzen fehlt das Attribut -> Migrate() legt einmalig den WS Client an
			$this->RegisterAttributeBoolean( 'WsMigrationDone', true );
			$this->RegisterAttributeString( 'localToken', '' );

			$this->RegisterTimer( 'Update Version', 0, "UNIFIPGW_updateVersion(\$_IPS['TARGET']);" );
			$this->RegisterTimer( 'WS Watchdog', 0, "UNIFIPGW_watchdogWS(\$_IPS['TARGET']);" );
		}

		public function Migrate(string $JSONData): string
		{
			// Diese Zeile nicht entfernen
			parent::Migrate($JSONData);

			$data = json_decode($JSONData, true);
			$changed = false;

			// Bestandsinstanzen mit hinterlegten Zugangsdaten hatten die inoffizielle API
			// implizit aktiv - den neuen Schalter daher einmalig auf aktiv setzen
			$cfg = $data['configuration'] ?? [];
			if (!isset($cfg['privApiActive']) && ($cfg['localUser'] ?? '') !== '' && ($cfg['localPassword'] ?? '') !== '') {
				$data['configuration']['privApiActive'] = true;
				$changed = true;
			}

			$done = (bool)($data['attributes']['WsMigrationDone'] ?? false);
			// Nur konfigurierte Bestandsinstanzen aus einer Version ohne I/O migrieren -
			// bei Neuerstellungen laeuft der regulaere Erstellprozess (Benutzer-Hoheit)
			$isLegacyInstance = !empty($data['configuration']['APIKey'] ?? '');
			if ($done || !$isLegacyInstance) {
				// keine weiteren Aenderungen notwendig
				return $changed ? json_encode($data) : '';
			}
			// Bestandsinstanz: WS Client einmalig anlegen und Migration als erledigt markieren
			$this->configureWsClient();
			$data['attributes']['WsMigrationDone'] = true;
			return json_encode($data);
		}

		// Nur der native WS Client ist als uebergeordnete Instanz zulaessig
		public function GetCompatibleParents(): string
		{
			return json_encode(['type' => 'require', 'moduleIDs' => ['{D68FD31F-0E90-7019-F16C-1949BD3079EF}']]);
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
			$vpos = 100;
			$this->MaintainVariable( 'applicationVersion', $this->Translate( 'Application Version' ), 3, '', $vpos++, $this->ReadPropertyBoolean("applicationVersion") );
			$APIKey = $this->ReadPropertyString( 'APIKey' );
			if (empty($APIKey))
			{
				// instance inactive
				$this->SetStatus( 104 );
				$this->SetTimerInterval( 'Update Version', 0 );
			} else {
				// instance active: vorher pruefen, ob der verbundene WS Client wirklich
				// die Geraete-Subscription dieser Instanz nutzt (siehe checkWsParent)
				if (IPS_GetKernelRunlevel() == KR_READY && !$this->checkWsParent()) {
					$this->SetStatus( 203 );
				} else {
					$this->SetStatus( 102 );
				}
				$this->SetSummary($this->ReadPropertyString("ServerAddress"));
				// Timer: Protect-Version regelmaessig aktualisieren (nur wenn Anzeige aktiv)
				$VersionTimerMS = $this->ReadPropertyInteger( 'VersionTimer' ) * 1000;
				if ( $this->ReadPropertyBoolean("applicationVersion") ) {
					$this->SetTimerInterval( 'Update Version', $VersionTimerMS );
				} else {
					$this->SetTimerInterval( 'Update Version', 0 );
				}
			}
			$this->SetTimerInterval( 'WS Watchdog', empty($APIKey) ? 0 : 60000 );
		}

		// Stellt sicher, dass ein WS Client als Parent vorhanden ist (z.B. nach Update von aelterer Version).
		// Die Konfiguration selbst uebernimmt das Framework ueber GetConfigurationForParent().
		// Begruendete Abweichung von den Store-Richtlinien (Anlage/Konfiguration einer Instanz):
		// Hier wird ausschliesslich die eigene Datenflusskette vervollstaendigt (erlaubte Ausnahme),
		// und nur EINMALIG aus Migrate() heraus beim Update von Version <2.0, bei der das Gateway
		// selbst noch der I/O war - der Nutzer hat den Parent also nie selbst angelegt.
		// IPS_SetConfiguration/IPS_ApplyChanges betreffen nur diese frisch erzeugte Instanz.
		private function configureWsClient(): void
		{
			$parentID = IPS_GetInstance($this->InstanceID)['ConnectionID'];
			if ($parentID > 0) {
				return;
			}
			if (IPS_GetKernelRunlevel() !== KR_READY) {
				return;
			}
			$parentID = @IPS_CreateInstance('{D68FD31F-0E90-7019-F16C-1949BD3079EF}');
			if (!$parentID) {
				$this->SendDebug("UnifiPGW", "WS Client konnte nicht angelegt werden", 0);
				return;
			}
			IPS_SetName($parentID, 'UniFi Protect WebSocket');
			IPS_ConnectInstance($this->InstanceID, $parentID);
			// Einmalige Erstkonfiguration der frisch angelegten Instanz;
			// danach pflegt das Framework die Konfiguration ueber GetConfigurationForParent()
			IPS_SetConfiguration($parentID, $this->GetConfigurationForParent());
			IPS_ApplyChanges($parentID);
			$this->SendDebug("UnifiPGW", "WS Client angelegt: " . $parentID, 0);
		}

		// Liefert die Konfiguration fuer den vorgelagerten WS Client; wird vom Framework angewendet
		public function GetConfigurationForParent(): string
		{
			$ip = $this->ReadPropertyString('ServerAddress');
			$APIKey = $this->ReadPropertyString('APIKey');
			return json_encode([
				'URL'               => 'wss://' . $ip . '/proxy/protect/integration/v1/subscribe/devices',
				'VerifyCertificate' => false,
				'Type'              => 0,
				'Headers'           => json_encode([
					['Name' => 'X-API-KEY', 'Value' => $APIKey]
				]),
				'Active'            => !empty($ip) && !empty($APIKey)
			]);
		}

		/**
		 * Prueft, ob der verbundene WS Client zur Geraete-Subscription dieser Instanz gehoert.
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
			return strpos($url, '/subscribe/devices') !== false;
		}

		// Ueberwacht die WebSocket-Verbindung: stoesst Reconnects an und nach
		// wiederhergestellter Verbindung einen Vollabgleich der Geraete
		public function watchdogWS(): void
		{
			$parentID = IPS_GetInstance($this->InstanceID)['ConnectionID'];
			if ($parentID <= 0) {
				return;
			}
			// Falscher WS Client verbunden (z.B. der des Events-Moduls)? Dann nicht
			// reconnecten, sondern den Fehler am Status sichtbar machen
			if (!$this->checkWsParent()) {
				$this->SetStatus(203);
				return;
			}
			if (IPS_GetInstance($this->InstanceID)['InstanceStatus'] == 203) {
				$this->SetStatus(102);
			}
			$status = IPS_GetInstance($parentID)['InstanceStatus'];
			$wasConnected = $this->GetBuffer('WsWasConnected');
			if ($status === 102) {
				if ($wasConnected === '0') {
					$this->SendDebug("UnifiPGW", "WebSocket wieder verbunden - starte Vollabgleich", 0);
					$this->SendDataToChildren(json_encode([
						'DataID' => '{C7147748-F01B-E4F9-D11E-72DFA08E7048}',
						'id' => '',
						'Api' => 'fullSync',
						'data' => ''
					]));
				}
				$this->SetBuffer('WsWasConnected', '1');
			} else {
				$this->SetBuffer('WsWasConnected', '0');
				if (!empty($this->ReadPropertyString('APIKey'))) {
					$this->SendDebug("UnifiPGW", "WebSocket nicht verbunden (Status " . $status . ") - Reconnect", 0);
					// Begruendete Abweichung von den Store-Richtlinien: IPS_ApplyChanges auf dem
					// eigenen Datenfluss-Parent stoesst nur einen Reconnect des WS Clients an -
					// es wird KEINE Konfiguration geaendert (der native WS Client bietet keine
					// eigene Reconnect-Funktion an).
					@IPS_ApplyChanges($parentID);
				}
			}
		}

		public function ReceiveData($JSONString): string
		{
			$data = json_decode($JSONString);
			if (!isset($data->Buffer)) {
				return '';
			}
			// Der I/O liefert den Payload hex-kodiert - zurueckwandeln in die Rohdaten
			$payload = hex2bin($data->Buffer);
			if ($payload === false) {
				$this->SendDebug("UnifiPGW", "WS-Payload nicht hex-dekodierbar", 0);
				return '';
			}
			$message = json_decode($payload, true);
			if (is_array($message)) {
				$this->SetBuffer('WsFragment', '');
				$this->processWsMessage($message);
				return '';
			}
			// Unvollstaendige Frames puffern, bis der JSON-Payload komplett ist
			$buffered = $this->GetBuffer('WsFragment') . $payload;
			$message = json_decode($buffered, true);
			if (is_array($message)) {
				$this->SetBuffer('WsFragment', '');
				$this->processWsMessage($message);
				return '';
			}
			if (strlen($buffered) > 2097152) {
				$this->SendDebug("UnifiPGW", "WS-Fragmentpuffer verworfen (>2MB)", 0);
				$buffered = '';
			}
			$this->SetBuffer('WsFragment', $buffered);
			return '';
		}

		private function processWsMessage(array $message): void
		{
			$deviceID = $message['item']['id'] ?? '';
			if ($deviceID === '') {
				$this->SendDebug("UnifiPGW", "WS-Update ohne Geraete-ID: " . json_encode($message), 0);
				return;
			}
			$this->SendDebug("UnifiPGW", "WS-Update (" . ($message['type'] ?? '?') . ") fuer " . $deviceID, 0);
			$this->SendDataToChildren(json_encode([
				'DataID' => '{C7147748-F01B-E4F9-D11E-72DFA08E7048}',
				'id' => $deviceID,
				'Api' => 'wsUpdate',
				'data' => json_encode($message)
			]));
		}

		public function updateVersion():void
		{
			if ( !$this->ReadPropertyBoolean("applicationVersion") ) {
				return;
			}
			$version = $this->getProtectVersion();
			$this->SendDebug("UnifiPGW", "Timer: Update Version: " . $version, 0);
			if ( @$this->GetIDForIdent('applicationVersion') ) {
				$this->SetValue('applicationVersion', $version);
			}
		}

		public function ForwardData($JSONString):string
		{
			$data = json_decode( $JSONString );
			#Message('UnifiPGW', $JSONString);
			$APIKey = $this->ReadPropertyString( 'APIKey' );
			if (empty($APIKey))
			{
				// instance inactive
				$this->SetStatus( 104 );
			} else {
				// instance active
				$this->SetStatus( 102 );
			}

			if (isset($data->Api)) {
				switch ($data->Api) {
					case 'setAlarmManager':
						$this->setAlarmManager($data->Param1);
						return serialize([]);
					case "getDevices":
						$array = $this->getDevices($data->Param1);
						return serialize($array);						
					case "getStreams":
						$this->SendDebug("UnifiPGW", "Get Streams for CameraID: " . $data->ID, 0);
						$array = $this->getStreams($data->ID);
						return serialize($array);
					case "getSnapshot":
						$ServerAddress = $this->ReadPropertyString( 'ServerAddress' );
						$APIKey = $this->ReadPropertyString( 'APIKey' );
						$cameraID = $data->ID;
						$highQuality = false;
						if (!empty($data->Param1)) {
							$param1 = json_decode($data->Param1, true);
							if (is_array($param1) && array_key_exists('supportFullHDSnapshot', $param1)) {
								$highQuality = (bool)$param1['supportFullHDSnapshot'];
							}
						}
						$url = 'https://'.$ServerAddress.'/proxy/protect/integration/v1/cameras/' . $cameraID . '/snapshot';
						if ($highQuality) {
							$url .= '?highQuality=true';
						}
						$array = array('apikey' => $APIKey, 'url' => $url);
						$this->SendDebug("UnifiPGW", "Snapshot: " . json_encode($array), 0);
						return serialize($array);
					case "createStream":
						$this->SendDebug("UnifiPGW", "Create Streams for CameraID: " . $data->ID, 0);
						$stream = $this->createStream($data->ID, $data->Param1);
						return serialize($stream);
					case "getDeviceData":
						$deviceData = $this->getDeviceData($data->ID, $data->Param1);
						return serialize($deviceData);
					case "patchSettingCamera":
						$setting = $this->patchSettingCamera($data->ID, $data->Param1);
						return serialize($setting);
					case "patchSettingSensor":
						$setting = $this->patchSettingSensor($data->ID, $data->Param1);
						return serialize($setting);
					case "patchSettingSpeaker":
						$setting = $this->patchSettingSpeaker($data->ID, $data->Param1);
						return serialize($setting);
					case "getDevicesConfig":
						$config = $this->getDevicesConfig();
						return serialize($config);
					case "getAlarmProfiles":
						$array = $this->getArmProfiles();
						return serialize($array);
					case "setCurrentArmProfile":
						$array = $this->setCurrentArmProfile($data->Param1);
						return serialize($array);
					case "enableArmAlarm":
						$array = $this->enableArmAlarm();
						return serialize($array);
					case "disableArmAlarm":
						$array = $this->disableArmAlarm();
						return serialize($array);
					case "getNvrs":
						$array = $this->getNvrs();
						return serialize($array);
					case "getAlarmState":
						$array = $this->getAlarmState();
						return serialize($array);
					case "armExternalProfile":
						$array = $this->armExternalProfile($data->Param1);
						return serialize($array);
					case "disarmExternalProfile":
						$array = $this->disarmExternalProfile($data->Param1);
						return serialize($array);
					case "privApi_isEnabled":
						// Fuer die Geraete-Konfiguration: ist die inoffizielle API im Gateway hinterlegt?
						return serialize($this->privApi_enabled());
					case "privApi_getWebhookAutomations":
						$array = $this->privApi_getWebhookAutomations();
						return serialize($array);
					case "privApi_getCamera":
						$array = $this->privApi_getCamera($data->ID);
						return serialize($array);
					case "privApi_getSensor":
						$array = $this->privApi_getSensor($data->ID);
						return serialize($array);
					case 'privApi_setRecordingMode':
						$payload = json_decode($data->Param1, true);
						$ret = $this->privApi_setRecordingMode($data->ID, $payload['recordingMode']);
						return serialize($ret);
					case 'privApi_setPrivacy':
						$payload = json_decode($data->Param1, true);
						$ret = $this->privApi_setPrivacy($data->ID, $payload['enabled'], $payload['micVolume'], $payload['recordingMode']);
						return serialize($ret);
					case 'ptzGoto':
						return serialize($this->ptzGoto($data->ID, (string)$data->Param1));
					case 'privApi_getPtzPresets':
						return serialize($this->privApi_getPtzPresets($data->ID));
					case 'privApi_getPatrolState':
						$payload = json_decode((string)$data->Param1, true);
						return serialize($this->privApi_getPatrolState($data->ID, !empty($payload['position'])));
					case 'privApi_getPtzHome':
						return serialize($this->privApi_getPtzHome($data->ID));
					case 'privApi_getPtzPosition':
						return serialize($this->privApi_enabled() ? $this->privApi_getPtzPosition($data->ID) : null);
					case 'privApi_setReturnHome':
						$payload = json_decode((string)$data->Param1, true);
						$ms = $payload['ms'] ?? null;
						return serialize($this->privApi_setReturnHome($data->ID, is_numeric($ms) ? (int)$ms : null));
					case 'ptzStopBuiltinPatrol':
						return serialize($this->ptzStopBuiltinPatrol($data->ID));
					case 'privApi_setAutoTracking':
						$payload = json_decode((string)$data->Param1, true);
						$zoom = $payload['zoom'] ?? null;
						return serialize($this->privApi_setAutoTracking($data->ID, (array)($payload['types'] ?? []), is_bool($zoom) ? $zoom : null));
					default:
						$this->SendDebug("UnifiPGW", "Unknown API: " . $data->Api, 0);
						break;
				}
			}
			return serialize([]);
		}

		public function Send( int $id,string $Api, string $Text ):void
		{
			$this->SendDataToChildren( json_encode( [ 'DataID' => '{C7147748-F01B-E4F9-D11E-72DFA08E7048}',
					'id' =>  $id,
					'Api'=> $Api,
					'data'=> $Text ]));
		}



		public function getApiData(string $endpoint = ''): array {
			$maxRetries = 3;
			$retry = 0;
			do {
				if (!IPS_SemaphoreEnter("UnifiProtectAPI", 50)) {
					$this->SendDebug("UnifiPGW", "Semaphore Timeout - Request abgebrochen", 0);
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

					$this->SendDebug("UnifiPGW", "API Endpoint: " . $RawData, 0);

					if ($RawData === false) {
						$this->SendDebug("UnifiPGW", "Curl error: " . $curl_error, 0);
						$this->SetStatus(201);
						return [];
					}

					if ($httpCode === 429) {
						$retryAfterHeader = $responseHeaders['retry-after'] ?? '';
						$retryAfter = is_numeric($retryAfterHeader) ? max(0.5, (float)$retryAfterHeader) : 0.5;
						$this->SendDebug("UnifiPGW", "Rate Limit erreicht, warte " . $retryAfter . "s", 0);
						$retry++;
						usleep((int)($retryAfter * 1_000_000));
						continue;
					}

					$JSONData = json_decode($RawData, true);
					if (isset($JSONData['statusCode']) && $JSONData['statusCode'] !== 200) {
						$this->SendDebug("UnifiPGW", "Curl error: " . $JSONData['statusCode'], 0);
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

		public function deleteApiData( string $endpoint = '' ):array {
			if (!IPS_SemaphoreEnter("UnifiProtectAPI", 500)) {
				$this->SendDebug("UnifiPGW", "Semaphore Timeout - Request abgebrochen", 0);
				return [];
			}

			try {
				$starttime=microtime(true);
				$ServerAddress = $this->ReadPropertyString( 'ServerAddress' );
				$APIKey = $this->ReadPropertyString( 'APIKey' );

				$ch = curl_init();
				curl_setopt( $ch, CURLOPT_URL, 'https://'.$ServerAddress.'/proxy/protect/integration/v1'.$endpoint );
				curl_setopt($ch, CURLOPT_CUSTOMREQUEST, "DELETE");
				curl_setopt( $ch, CURLOPT_RETURNTRANSFER, true );
				curl_setopt( $ch, CURLOPT_SSL_VERIFYPEER, false );
				curl_setopt( $ch, CURLOPT_SSL_VERIFYHOST, false );
				curl_setopt( $ch, CURLOPT_HTTPHEADER, array( 'X-API-KEY:'.$APIKey ) );
				curl_setopt( $ch, CURLOPT_SSLVERSION, 'CURL_SSLVERSION_TLSv1' );
				$RawData = curl_exec($ch);
				$curl_error = curl_error($ch);  
				curl_close( $ch );
				$this->SendDebug("UnifiPGW", "API Endpoint: " .$RawData, 0);
				if ($RawData === false) {
					// Handle error
					$this->SendDebug("UnifiPGW", "Curl error: " . $curl_error, 0);
					$this->SetStatus( 201 ); // Set status to error
					return [];
				}
				$JSONData = json_decode( $RawData, true );
				if ( isset( $JSONData[ 'statusCode' ] ) ) {
					if ($JSONData[ 'statusCode' ]<> 200) {
						// instance inactive
						$this->SendDebug("UnifiPGW", "Curl error: " . $JSONData[ 'statusCode' ], 0);
						$this->SetStatus( $JSONData[ 'statusCode' ] );
					}
				}						
				$elapsed = microtime(true) - $starttime;
				if($elapsed < 0.05) {
					usleep((int)((0.05 - $elapsed) * 1000000));
				}
				return [];
			} finally {
				// Semaphore freigeben
				IPS_SemaphoreLeave("UnifiProtectAPI");
			}
		}

		public function patchApiData( string $endpoint = '', string $PostData = '' ):array {
			if (!IPS_SemaphoreEnter("UnifiProtectAPI", 500)) {
				$this->SendDebug("UnifiPGW", "Semaphore Timeout - Request abgebrochen", 0);
				return [];
			}

			try {
				$starttime=microtime(true);
				$ServerAddress = $this->ReadPropertyString( 'ServerAddress' );
				$APIKey = $this->ReadPropertyString( 'APIKey' );

				$ch = curl_init();
				curl_setopt( $ch, CURLOPT_URL, 'https://'.$ServerAddress.'/proxy/protect/integration/v1'.$endpoint );
				curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'PATCH');
				curl_setopt( $ch, CURLOPT_RETURNTRANSFER, true );
				curl_setopt( $ch, CURLOPT_POSTFIELDS, $PostData );
				curl_setopt( $ch, CURLOPT_SSL_VERIFYPEER, false );
				curl_setopt( $ch, CURLOPT_SSL_VERIFYHOST, false );
				curl_setopt( $ch, CURLOPT_HTTPHEADER, array('Content-Type: application/json', 'X-API-KEY:'.$APIKey ) );
				curl_setopt( $ch, CURLOPT_SSLVERSION, 'CURL_SSLVERSION_TLSv1' );
				curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 5);
				curl_setopt($ch, CURLOPT_TIMEOUT, 10);  
				$RawData = curl_exec($ch);
				$curl_error = curl_error($ch); // ✅ VOR curl_close() speichern
        		curl_close( $ch );
				$this->SendDebug("UnifiPGW", "API Endpoint: " .$RawData, 0);
				if ($RawData === false) {
					// Handle error
					$this->SendDebug("UnifiPGW", "Curl error: " . $curl_error, 0);
					$this->SetStatus( 201 ); // Set status to error
					return [];
				}
				$JSONData = json_decode( $RawData, true );
				if ( isset( $JSONData[ 'statusCode' ] ) ) {
					if ($JSONData[ 'statusCode' ]<> 200) {
						// instance inactive
						$this->SendDebug("UnifiPGW", "Curl error: " . $JSONData[ 'statusCode' ], 0);
						$this->SetStatus( $JSONData[ 'statusCode' ] );
					}
				}
				$elapsed = microtime(true) - $starttime;
				if($elapsed < 0.05) {
					usleep((int)((0.05 - $elapsed) * 1000000));
				}
				return [];
			} finally {
				// Semaphore freigeben
				IPS_SemaphoreLeave("UnifiProtectAPI");
			}
		}

		public function getApiDataPost( string $endpoint = '', string $PostData = '' ):array {
			if (!IPS_SemaphoreEnter("UnifiProtectAPI", 500)) {
				$this->SendDebug("UnifiPGW", "Semaphore Timeout - Request abgebrochen", 0);
				return [];
			}

			try {
				$starttime=microtime(true);	
				$ServerAddress = $this->ReadPropertyString( 'ServerAddress' );
				$APIKey = $this->ReadPropertyString( 'APIKey' );
				$this->SendDebug("UnifiPGW", "PostData: " . $PostData, 0);
				$ch = curl_init();
				curl_setopt( $ch, CURLOPT_URL, 'https://'.$ServerAddress.'/proxy/protect/integration/v1'.$endpoint );				
				curl_setopt( $ch, CURLOPT_POST, true );
				curl_setopt( $ch, CURLOPT_POSTFIELDS, $PostData );			
				curl_setopt( $ch, CURLOPT_RETURNTRANSFER, true );
				curl_setopt( $ch, CURLOPT_SSL_VERIFYPEER, false );
				curl_setopt( $ch, CURLOPT_SSL_VERIFYHOST, false );
				curl_setopt( $ch, CURLOPT_HTTPHEADER, array('Content-Type: application/json', 'X-API-KEY:'.$APIKey ) );
				curl_setopt( $ch, CURLOPT_SSLVERSION, 'CURL_SSLVERSION_TLSv1' );
				curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 5);
				curl_setopt($ch, CURLOPT_TIMEOUT, 10);  
				$RawData = curl_exec($ch);
				$curl_error = curl_error($ch); // ✅ VOR curl_close() speichern
        		curl_close( $ch );
				$this->SendDebug("UnifiPGW", "API Endpoint: " .$RawData, 0);
				if ($RawData === false) {
					// Handle error
					$this->SendDebug("UnifiPGW", "Curl error: " . $curl_error, 0);
					$this->SetStatus( 201 ); // Set status to error
					return [];
				}
				$JSONData = json_decode( $RawData, true );
				if ( isset( $JSONData[ 'statusCode' ] ) ) {
					if ($JSONData[ 'statusCode' ]<> 200) {
						// instance inactive
						$this->SendDebug("UnifiPGW", "Curl error: " . $JSONData[ 'statusCode' ], 0);
						$this->SetStatus( $JSONData[ 'statusCode' ] );
					}
				}
				$elapsed = microtime(true) - $starttime;
				if($elapsed < 0.05) {
					usleep((int)((0.05 - $elapsed) * 1000000));
				}
				if ( $JSONData === null ) {
					$this->SendDebug("UnifiPGW", "JSON Decode error: " . json_last_error_msg(), 0);
					return [];
				}
				return $JSONData;
			} finally {
				// Semaphore freigeben
				IPS_SemaphoreLeave("UnifiProtectAPI");
			}
		}

		/**
		 * POST ohne Body fuer Endpunkte, die mit 204 und leerem Body antworten (PTZ goto).
		 * getApiDataPost wertet einen leeren Body als JSON-Fehler und eignet sich dafuer nicht.
		 * Liefert HTTP-Code (0 = keine Antwort) und Body. Fehler einer einzelnen Kamera
		 * (z.B. 404 bei fehlendem Preset) setzen bewusst nicht den Status des Gateways.
		 */
		private function postApiNoContent(string $endpoint): array {
			$maxRetries = 2;
			$retry = 0;
			do {
				if (!IPS_SemaphoreEnter("UnifiProtectAPI", 500)) {
					$this->SendDebug("UnifiPGW", "Semaphore Timeout - Request abgebrochen", 0);
					return ['code' => 0, 'body' => ''];
				}
				try {
					$starttime = microtime(true);
					$ServerAddress = $this->ReadPropertyString('ServerAddress');
					$APIKey = $this->ReadPropertyString('APIKey');
					$responseHeaders = [];
					$ch = curl_init();
					curl_setopt($ch, CURLOPT_URL, 'https://' . $ServerAddress . '/proxy/protect/integration/v1' . $endpoint);
					curl_setopt($ch, CURLOPT_POST, true);
					curl_setopt($ch, CURLOPT_POSTFIELDS, '');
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

					$this->SendDebug("UnifiPGW", "POST " . $endpoint . ": httpcode=" . $httpCode . ", body=" . (is_string($RawData) ? $RawData : ''), 0);

					if ($RawData === false) {
						$this->SendDebug("UnifiPGW", "Curl error: " . $curl_error, 0);
						return ['code' => 0, 'body' => ''];
					}

					if ($httpCode === 429) {
						$retryAfterHeader = $responseHeaders['retry-after'] ?? '';
						$retryAfter = is_numeric($retryAfterHeader) ? max(0.5, (float)$retryAfterHeader) : 0.5;
						$this->SendDebug("UnifiPGW", "Rate Limit erreicht, warte " . $retryAfter . "s", 0);
						$retry++;
						usleep((int)($retryAfter * 1_000_000));
						continue;
					}

					$elapsed = microtime(true) - $starttime;
					if ($elapsed < 0.05) {
						usleep((int)((0.05 - $elapsed) * 1_000_000));
					}
					return ['code' => $httpCode, 'body' => (string)$RawData];
				} finally {
					IPS_SemaphoreLeave("UnifiProtectAPI");
				}
			} while ($retry < $maxRetries);

			return ['code' => 429, 'body' => ''];
		}

		/**
		 * Stoppt eine laufende Protect-eigene Patrol (activePatrolSlot), damit sie nicht gegen die
		 * Patrol des Moduls arbeitet. active: der gestoppte Patrol-Slot oder null, wenn keine lief.
		 */
		private function ptzStopBuiltinPatrol(string $cameraID): array {
			if ($cameraID === '') {
				return ['active' => null, 'ok' => false];
			}
			$cam = $this->getApiData('/cameras/' . rawurlencode($cameraID));
			$slot = is_array($cam) ? ($cam['activePatrolSlot'] ?? null) : null;
			if (!is_numeric($slot)) {
				return ['active' => null, 'ok' => true];
			}
			$res = $this->postApiNoContent('/cameras/' . rawurlencode($cameraID) . '/ptz/patrol/stop');
			$this->SendDebug("UnifiPGW", "ptzStopBuiltinPatrol: slot=" . (int)$slot . ", code=" . $res['code'], 0);
			return ['active' => (int)$slot, 'ok' => $res['code'] === 204];
		}

		/**
		 * Faehrt eine PTZ-Kamera auf einen Preset-Slot (-1 = Home) ueber die offizielle API.
		 * reason: '' (ok), invalid_slot, preset_not_found, not_found, rate_limited, no_response, failed.
		 * preset_not_found erkennt die Antwort {"name":"NOT_FOUND","entity":"preset"} - der Slot
		 * ist auf der Kamera nicht belegt.
		 */
		private function ptzGoto(string $cameraID, string $slot): array {
			if ($cameraID === '' || !preg_match('/^-?\d+$/', $slot) || (int)$slot < -1) {
				$this->SendDebug("UnifiPGW", "ptzGoto: ungueltige Kamera oder Slot (" . $cameraID . ", " . $slot . ")", 0);
				return ['ok' => false, 'code' => 0, 'reason' => 'invalid_slot', 'error' => ''];
			}
			$res = $this->postApiNoContent('/cameras/' . rawurlencode($cameraID) . '/ptz/goto/' . (int)$slot);
			$code = $res['code'];
			$error = json_decode($res['body'], true);
			$message = is_array($error) ? (string)($error['error'] ?? '') : '';
			if ($code === 204) {
				$reason = '';
			} elseif ($code === 404 && is_array($error) && ($error['entity'] ?? '') === 'preset') {
				$reason = 'preset_not_found';
			} elseif ($code === 404) {
				$reason = 'not_found';
			} elseif ($code === 429) {
				$reason = 'rate_limited';
			} elseif ($code === 0) {
				$reason = 'no_response';
			} else {
				$reason = 'failed';
			}
			$this->SendDebug("UnifiPGW", "ptzGoto: camera=" . $cameraID . ", slot=" . (int)$slot . ", code=" . $code . ", reason=" . ($reason === '' ? 'ok' : $reason), 0);
			return ['ok' => $reason === '', 'code' => $code, 'reason' => $reason, 'error' => $message];
		}

		public function getProtectVersion ():string {
			$version=$this->getApiData( '/meta/info' );
			$this->SendDebug("UnifiPGW", "Protect Version: " . ($version['applicationVersion'] ?? ''), 0);
			return $version['applicationVersion'] ?? '';
		}



		public function getDevices(string $deviceType):array{
			if (empty($deviceType)) {
				$this->SendDebug("UnifiPGW", "Device type is empty, returning empty array.", 0);
				return [];
			}
			if ($deviceType === 'Camera') {
				$JSONData = $this->getCameras();
			} elseif ($deviceType === 'UP-Sense' || $deviceType === 'UP-AirQuality') {
				$JSONData = $this->getSensors();
			} elseif ($deviceType === 'Chime') {
				$JSONData = $this->getChimes();
			} elseif ($deviceType === 'Lights') {
				$JSONData = $this->getLights();
			} elseif ($deviceType === 'Speaker') {
				$JSONData = $this->getSpeakers();
			} else {
				$this->SendDebug("UnifiPGW", "Unknown device type: " . $deviceType, 0);
				return [];
			}
			$this->SendDebug("UnifiPGW", "Devices: " . json_encode($JSONData), 0);
			return $JSONData;
		}


		public function getCameras():array {			
			$JSONData = $this->getApiData( '/cameras' );
			$value = [];
			if ( is_array( $JSONData ) && isset( $JSONData ) ) {
				if (isset($JSONData)) {
					$devices = $JSONData;
					usort( $devices, function ( $a, $b ) {
						return strcmp($a['name'], $b['name']);
					});

					foreach ( $devices as $device ) {
						$value[] = [
							'caption'=>$device[ 'name' ],
							'value'=> $device[ 'id' ]
						];
					}
				} else {
					$value[] = [
						'caption'=>$this->Translate('default'),
						'value'=> 'default'
					];
				}
				return $value;
			}
		}

		public function getSensors():array {
			$JSONData = $this->getApiData( '/sensors' );
			$value = [];
			if ( is_array( $JSONData ) && isset( $JSONData ) ) {
				if (isset($JSONData)) {
					$devices = $JSONData;
					usort( $devices, function ( $a, $b ) {
						return strcmp($a['name'], $b['name']);
					});

					foreach ( $devices as $device ) {
						$value[] = [
							'caption'=>$device[ 'name' ],
							'value'=> $device[ 'id' ]
						];
					}
				} else {
					$value[] = [
						'caption'=>'default',
						'value'=> 'default'
					];
				}
				return $value;
			}
		}

		public function getChimes():array {
			$JSONData = $this->getApiData( '/chimes' );
			$value = [];
			if ( is_array( $JSONData ) && isset( $JSONData ) ) {
				if (isset($JSONData)) {
					$devices = $JSONData;
					usort( $devices, function ( $a, $b ) {
						return strcmp($a['name'], $b['name']);
					});

					foreach ( $devices as $device ) {
						$value[] = [
							'caption'=>$device[ 'name' ],
							'value'=> $device[ 'id' ]
						];
					}
				} else {
					$value[] = [
						'caption'=>'default',
						'value'=> 'default'
					];
				}
				return $value;
			}
		}

		public function getLights():array {
			$JSONData = $this->getApiData( '/lights' );
			$value = [];
			if ( is_array( $JSONData ) && isset( $JSONData ) ) {
				if (isset($JSONData)) {
					$devices = $JSONData;
					usort( $devices, function ( $a, $b ) {
						return strcmp($a['name'], $b['name']);
					});

					foreach ( $devices as $device ) {
						$value[] = [
							'caption'=>$device[ 'name' ],
							'value'=> $device[ 'id' ]
						];
					}
				} else {
					$value[] = [
						'caption'=>'default',
						'value'=> 'default'
					];
				}
				return $value;
			}
		}

		public function getSpeakers():array {
			$JSONData = $this->getApiData( '/speakers' );
			$value = [];
			if ( is_array( $JSONData ) && isset( $JSONData ) ) {
				if (isset($JSONData)) {
					$devices = $JSONData;
					usort( $devices, function ( $a, $b ) {
						return strcmp($a['name'], $b['name']);
					});

					foreach ( $devices as $device ) {
						$value[] = [
							'caption'=>$device[ 'name' ],
							'value'=> $device[ 'id' ]
						];
					}
				} else {
					$value[] = [
						'caption'=>'default',
						'value'=> 'default'
					];
				}
				return $value;
			}
		}

		public function createStream(string $cameraID, string $streamType):array {
			// Falls $streamType ein JSON-String ist, dekodieren
			if (is_string($streamType) && $this->isJson($streamType)) {
				$decoded = json_decode($streamType, true);
				if (isset($decoded['qualities']) && is_array($decoded['qualities'])) {
					$gewünschteStreams = $decoded['qualities'];
				} else {
					$gewünschteStreams = [];
				}
			} else {
				$gewünschteStreams = is_array($streamType) ? $streamType : [$streamType];
			}
			$gewünschteStreams = array_map('strval', array_map('trim', $gewünschteStreams));

			// Aktive Streams holen
			$aktiveStreams = $this->getStreams($cameraID);

			// Aktive Qualitäten extrahieren
			$aktiveQualities = [];
			foreach ($aktiveStreams as $quality => $url) {
				if (!is_null($url)) {
					$aktiveQualities[] = (string)$quality;
				}
			}

			$this->SendDebug("UnifiPGW", "Aktive Streams: " . json_encode($aktiveQualities), 0);
			$this->SendDebug("UnifiPGW", "Gewünschte Streams: " . json_encode($gewünschteStreams), 0);

			// Streams löschen, die aktiv sind und NICHT mehr gewünscht werden
			$zuLoeschen = [];
			foreach ($aktiveQualities as $quality) {
				if (!in_array($quality, $gewünschteStreams, true)) {
					$zuLoeschen[] = $quality;
				}
			}
			if (!empty($zuLoeschen)) {
				$query = http_build_query(['qualities' => $zuLoeschen]);
				$this->SendDebug("UnifiPGW", "Delete: " . $query, 0);
				$this->deleteApiData('/cameras/' . $cameraID . '/rtsps-stream?' . $query);
			}
			// Streams anlegen, die gewünscht sind und noch nicht aktiv sind
			$neueQualities = [];
			foreach ($gewünschteStreams as $quality) {
				if (!in_array($quality, $aktiveQualities, true)) {
					$neueQualities[] = $quality;
				}
			}
			if (!empty($neueQualities)) {
			$this->SendDebug("UnifiPGW", "Create: " . json_encode($neueQualities), 0);
			$this->getApiDataPost(
				'/cameras/' . $cameraID . '/rtsps-stream',
				json_encode(['qualities' => $neueQualities])
			);
		}

			// Rückgabe: neue Liste der aktiven Streams
			return $this->getStreams($cameraID);
		}

		// Hilfsfunktion zum Erkennen von JSON
		private function isJson($string) {
			json_decode($string);
			return (json_last_error() == JSON_ERROR_NONE);
		}
		public function setAlarmManager(string $webhookID):array {
			$JSONData = $this->getApiDataPost( '/alarm-manager/webhook/' . $webhookID );
			$this->SendDebug("UnifiPGW", "setAlarmManager: " . json_encode($JSONData), 0);
			return $JSONData;
		}

		// Ab Protect 7.4 (mit UniFi OS 6.1) laeuft die Alarmverwaltung ueber den globalen
		// Alarm Manager; die lokalen /arm-profiles-Endpunkte antworten dann mit einem Fehler.
		// Massgeblich ist laut API-Doku das NVR-Flag, nicht die Versionsnummer.
		private function usesExternalAlarmManager(array $nvr): bool {
			return !empty( $nvr['featureFlags']['useExternalAlarmManager'] );
		}

		// Profile des globalen Alarm Managers, reduziert auf die im Modul genutzten Felder
		private function getExternalArmProfiles():array {
			$JSONData = $this->getApiData( '/external/arm-profiles' );
			$this->SendDebug("UnifiPGW", "getExternalArmProfiles: " . json_encode($JSONData), 0);
			if ( !is_array( $JSONData ) ) {
				return [];
			}
			$value = [];
			foreach ( $JSONData as $profile ) {
				if ( !is_array( $profile ) || !isset( $profile['id'] ) ) {
					continue;
				}
				$value[] = [
					'id'              => (string)$profile['id'],
					'name'            => (string)( $profile['title'] ?? $profile['id'] ),
					'state'           => (string)( $profile['state'] ?? '' ),
					'stateSetAt'      => (string)( $profile['state_set_at'] ?? '' ),
					'activationDelay' => (int)( $profile['activation_delay'] ?? 0 )
				];
			}
			usort( $value, function ( $a, $b ) {
				return strcmp( $a['name'], $b['name'] );
			});
			return $value;
		}

		/**
		 * Liefert den Alarm-Zustand in einer einheitlichen Form fuer beide Betriebsarten
		 * (lokaler Alarm Manager bis Protect 7.3 / globaler Alarm Manager ab 7.4):
		 * external, profiles[id,name,state], status, activeProfileId, armedAt (Unix), breach.
		 * status nutzt in beiden Faellen die Werte disabled/arming/armed/disarming/breach.
		 */
		public function getAlarmState():array {
			$nvr = $this->getNvrs();
			if ( empty( $nvr ) ) {
				return [];
			}
			if ( !$this->usesExternalAlarmManager( $nvr ) ) {
				$armMode   = ( isset( $nvr['armMode'] ) && is_array( $nvr['armMode'] ) ) ? $nvr['armMode'] : [];
				$status    = strtolower( (string)( $armMode['status'] ?? '' ) );
				$armedAtMs = (int)( $armMode['armedAt'] ?? 0 );
				return [
					'external'        => false,
					'profiles'        => $this->getLocalArmProfiles(),
					'status'          => $status,
					'activeProfileId' => (string)( $armMode['armProfileId'] ?? '' ),
					'armedAt'         => $armedAtMs > 0 ? intdiv( $armedAtMs, 1000 ) : 0,
					'breach'          => (int)( $armMode['breachDetectedAt'] ?? 0 ) > 0 || $status === 'breach'
				];
			}
			// Globaler Alarm Manager: der Zustand haengt am einzelnen Profil. Fuer die Anzeige
			// zaehlt das "kritischste" nicht-unscharfe Profil (Ausloesung vor scharf vor Scharfschaltung).
			$profiles = $this->getExternalArmProfiles();
			$rank     = [ 'breached' => 4, 'breaching' => 4, 'armed' => 3, 'arming' => 2 ];
			$active   = null;
			foreach ( $profiles as $profile ) {
				$r = $rank[ $profile['state'] ] ?? 0;
				if ( $r > 0 && ( $active === null || $r > ( $rank[ $active['state'] ] ?? 0 ) ) ) {
					$active = $profile;
				}
			}
			$statusMap = [ 'breached' => 'breach', 'breaching' => 'breach', 'armed' => 'armed', 'arming' => 'arming' ];
			$status    = $active === null ? 'disabled' : ( $statusMap[ $active['state'] ] ?? 'disabled' );
			$armedAt   = ( $active !== null && $active['stateSetAt'] !== '' ) ? (int)strtotime( $active['stateSetAt'] ) : 0;
			return [
				'external'        => true,
				'profiles'        => $profiles,
				'status'          => $status,
				'activeProfileId' => $active === null ? '' : $active['id'],
				'armedAt'         => max( 0, $armedAt ),
				'breach'          => $status === 'breach'
			];
		}

		// Globaler Alarm Manager: ein Profil scharf schalten
		public function armExternalProfile(string $profileID):array {
			if ( empty( $profileID ) ) {
				$this->SendDebug("UnifiPGW", "armExternalProfile: empty profile ID", 0);
				return [];
			}
			$this->getApiDataPost( '/external/arm-profiles/' . rawurlencode( $profileID ) . '/actions/arm' );
			return [];
		}

		// Globaler Alarm Manager: ein Profil unscharf schalten; ohne ID alle nicht-unscharfen Profile
		public function disarmExternalProfile(string $profileID):array {
			$ids = [];
			if ( !empty( $profileID ) ) {
				$ids[] = $profileID;
			} else {
				foreach ( $this->getExternalArmProfiles() as $profile ) {
					if ( $profile['state'] !== 'disarmed' && $profile['state'] !== '' ) {
						$ids[] = $profile['id'];
					}
				}
			}
			foreach ( $ids as $id ) {
				$this->getApiDataPost( '/external/arm-profiles/' . rawurlencode( $id ) . '/actions/disarm' );
			}
			return [];
		}

		public function getArmProfiles():array {
			// Im globalen Modus die Profile des globalen Alarm Managers liefern
			if ( $this->usesExternalAlarmManager( $this->getNvrs() ) ) {
				return $this->getExternalArmProfiles();
			}
			return $this->getLocalArmProfiles();
		}

		// Profile des lokalen Alarm Managers (bis Protect 7.3 bzw. ohne globalen Alarm Manager)
		private function getLocalArmProfiles():array {
			$JSONData = $this->getApiData( '/arm-profiles' );
			$this->SendDebug("UnifiPGW", "getArmProfiles: " . json_encode($JSONData), 0);
			if ( !is_array( $JSONData ) ) {
				return [];
			}
			// Endpoint liefert ein reines Array von Profilen zurück
			$value = [];
			foreach ( $JSONData as $profile ) {
				if ( !is_array( $profile ) || !isset( $profile['id'] ) ) {
					continue;
				}
				$value[] = [
					'id'   => $profile['id'],
					'name' => $profile['name'] ?? $profile['id']
				];
			}
			usort( $value, function ( $a, $b ) {
				return strcmp( $a['name'], $b['name'] );
			});
			return $value;
		}

		public function setCurrentArmProfile(string $profileID):array {
			if ( empty( $profileID ) ) {
				$this->SendDebug("UnifiPGW", "setCurrentArmProfile: empty profile ID", 0);
				return [];
			}
			$this->patchApiData( '/arm-profiles/settings', json_encode( [ 'armProfileId' => $profileID ] ) );
			return [];
		}

		public function getNvrs():array {
			$JSONData = $this->getApiData( '/nvrs' );
			$this->SendDebug("UnifiPGW", "getNvrs: " . json_encode($JSONData), 0);
			if ( !is_array( $JSONData ) ) {
				return [];
			}
			// Endpoint kann ein einzelnes Objekt oder ein Array von NVRs liefern
			if ( isset( $JSONData['id'] ) || isset( $JSONData['armMode'] ) ) {
				return $JSONData;
			}
			foreach ( $JSONData as $nvr ) {
				if ( is_array( $nvr ) ) {
					return $nvr;
				}
			}
			return [];
		}

		public function enableArmAlarm():array {
			$this->getApiDataPost( '/arm-profiles/enable' );
			return [];
		}

		public function disableArmAlarm():array {
			$this->getApiDataPost( '/arm-profiles/disable' );
			return [];
		}

		public function getStreams(string $cameraID):array {
			$JSONData = $this->getApiData( '/cameras/' . $cameraID . '/rtsps-stream' );
			$this->SendDebug("UnifiPGW", "getStreams: " . json_encode($JSONData), 0);
			return $JSONData;
		}

		public function patchSettingCamera(string $cameraID, string $setting):array {
			$JSONData = $this->patchApiData( '/cameras/' . $cameraID, $setting);
			return $JSONData;
		}

		public function patchSettingSensor(string $sensorID, string $setting):array {
			$JSONData = $this->patchApiData( '/sensors/' . $sensorID, $setting);
			return $JSONData;
		}

		public function patchSettingSpeaker(string $speakerID, string $setting):array {
			$JSONData = $this->patchApiData( '/speakers/' . $speakerID, $setting);
			return $JSONData;
		}
		public function getDeviceData(string $deviceID,string $deviceType):array {
			if (empty($deviceID)) {
				$this->SendDebug("UnifiPGW", "Device ID is empty, returning empty array.", 0);
				return [];
			}
			if ($deviceType === 'Camera') {
				$JSONData = $this->getApiData( '/cameras/' . $deviceID );
			} elseif ($deviceType === 'UP-Sense' || $deviceType === 'UP-AirQuality') {
				$JSONData = $this->getApiData( '/sensors/' . $deviceID );
			} elseif ($deviceType === 'Light') {
				$JSONData = $this->getApiData( '/lights/' . $deviceID );
			} elseif ($deviceType === 'Chime') {
				$JSONData = $this->getApiData( '/chimes/' . $deviceID );
			} elseif ($deviceType === 'Speaker') {
				$JSONData = $this->getApiData( '/speakers/' . $deviceID );
			} else {
				$this->SendDebug("UnifiPGW", "Unknown device type: " . $deviceType, 0);
				return [];
			}			
			return $JSONData;
		}

		public function GetConfigurationForm():string {
			$ServerAddress = $this->ReadPropertyString( 'ServerAddress' );
			$APIKey = $this->ReadPropertyString( 'APIKey' );

			$arrayStatus = array();
			$arrayStatus[] = array( 'code' => 102, 'icon' => 'active', 'caption' => $this->Translate('Instance is active') );
			$arrayStatus[] = array( 'code' => 201, 'icon' => 'inactive', 'caption' => $this->Translate('Instance is faulty: Data query error') );
			$arrayStatus[] = array( 'code' => 203, 'icon' => 'inactive', 'caption' => $this->Translate('Wrong WebSocket Client connected (expected /subscribe/devices) - Gateway and Events each need their own WS Client') );
			$arrayStatus[] = array( 'code' => 400, 'icon' => 'inactive', 'caption' => $this->Translate('Instance is faulty: Bad Request' ));
			$arrayStatus[] = array( 'code' => 401, 'icon' => 'inactive', 'caption' => $this->Translate('Instance is faulty: Unauthorized' ));
			$arrayStatus[] = array( 'code' => 403, 'icon' => 'inactive', 'caption' => $this->Translate('Instance is faulty: Forbidden') );
			$arrayStatus[] = array( 'code' => 404, 'icon' => 'inactive', 'caption' => $this->Translate('Instance is faulty: Not Found') );
			$arrayStatus[] = array( 'code' => 429, 'icon' => 'inactive', 'caption' => $this->Translate('Instance is faulty: Rate Limit') );
			$arrayStatus[] = array( 'code' => 500, 'icon' => 'inactive', 'caption' => $this->Translate('Instance is faulty: Server Error') );
			$arrayStatus[] = array( 'code' => 502, 'icon' => 'inactive', 'caption' => $this->Translate('Instance is faulty: Bad Gateway') );

			$arraySort = array();
			#$arraySort = array( 'column' => 'DeviceName', 'direction' => 'ascending' );

			$arrayElements = array();

			$arrayElements[] = [
				'type'    => 'PopupAlert',
				'name'    => 'MessagePopup',
				'visible' => false,
				'popup'   => [
					'items'   => [
						[
							'type'    => 'Label',
							'name'    => 'MessagePopup_text',
							'caption' => '',
						],
					],
				],
			];

			$arrayElements[] = array( 'type' => 'Label','bold' => true, 'label' => $this->Translate('UniFi Protect Gateway'));
			$arrayElements[] = array( 'type' => 'Label', 'label' => $this->Translate('Please create API Key under "UniFi Network > Settings > Control Plane > Integrations"'));
			$arrayElements[] = array( 'type' => 'ValidationTextBox', 'name' => 'ServerAddress', 'caption' => $this->Translate('Unifi Device IP'), 'validate' => "^(([a-zA-Z0-9\\.\\-\\_]+(\\.[a-zA-Z]{2,3})+)|(\\b(?:(?:25[0-5]|2[0-4][0-9]|[01]?[0-9][0-9]?)\\.){3}(?:25[0-5]|2[0-4][0-9]|[01]?[0-9][0-9]?)\\b))$" );

			$arrayElements[] = [
				'type'      => 'ExpansionPanel',
				'caption'   => 'Public API (required)',
				'expanded'  => true,
				'items'     => [
					[
						'type'    => 'ValidationTextBox',
						'name'    => 'APIKey',
						'caption' => $this->Translate('API key'),
					],
				],
			];

			$arrayElements[] = [
				'type'      => 'ExpansionPanel',
				'caption'   => 'Unofficial API (optional)',
				'expanded'  => $this->ReadPropertyBoolean('privApiActive'),
				'items'     => [
					[
						'type'    => 'CheckBox',
						'name'    => 'privApiActive',
						'caption' => $this->Translate('Enable unofficial API')
					],
					[
						'type'    => 'ValidationTextBox',
						'name'    => 'localUser',
						'caption' => $this->Translate('Local UniFi user')
					],
					[
						'type'    => 'PasswordTextBox',
						'name'    => 'localPassword',
						'caption' => $this->Translate('Password of local user')
					],
				],
			];

			$arrayElements[] = array( 'type' => 'CheckBox', 'name' => 'applicationVersion', 'caption' => $this->Translate('Show Application Version') );
			$arrayElements[] = array( 'type' => 'NumberSpinner', 'name' => 'VersionTimer', 'caption' => $this->Translate('Version update interval (s) -> 0=Off') );

			if ( !empty( $APIKey && $this->GetStatus() === 102)) {
				if ($this->ReadPropertyBoolean("applicationVersion")) {
					$this->SetValue('applicationVersion', $this->getProtectVersion());
				}

				$arrayElements[] = array( 'type' => 'Label', 'label' => $this->Translate('Protect Application Version: ').$this->getProtectVersion() );           
			} else {
				$arrayElements[] = array( 'type' => 'Label', 'label' => $this->Translate('Protect Application Version: not found') );
			}
		
			#$arrayElements[] = array( 'type' => 'Select', 'name' => 'Site', 'caption' => 'Site', 'options' => $arrayOptions );

			$arrayActions = [];

            $arrayActions[] = [
                'type'    => 'Button',
                'caption' => 'Test access',
                'onClick' => 'IPS_RequestAction(' . $this->InstanceID . ', "TestAccess", "");',
            ];

			return JSON_encode( array( 'status' => $arrayStatus, 'elements' => $arrayElements, 'actions' => $arrayActions ) );
    	}

		public function getDevicesConfig():array {
			$value = [];
        	$cameras = $this->getApiData( '/cameras/' );
			$this->SendDebug("UnifiPGW", "getDevicesConfig: " . json_encode($cameras), 0);
			if ( is_array( $cameras ) && isset( $cameras ) )
			{
				$this->SendDebug("UnifiPGW", json_encode($cameras), 0);
				usort( $cameras, function ( $a, $b ) {
					return $a[ 'name' ]>$b[ 'name' ];
					});
				foreach ( $cameras as $camera ) {                         
					$addValue = array(
						'Name'	=>$camera[ 'name' ],
						'Type'	=>$camera[ 'modelKey' ],
						'State' =>$camera['state'],
						'ID'		=>isset( $camera[ 'id' ] ) ? $camera[ 'id' ] : $this->Translate('missing') ,                    
						'instanceID'	=>$this->getInstanceIDForGuid( isset( $camera[ 'id' ] ) ? $camera[ 'id' ] : '', '{F78D1159-D735-D23A-0A97-69F07962BB89}' )
					);
					if (isset($camera['id']) && !empty($camera['id'])) {
						$streams=$this->getStreams($camera['id']);
						$this->SendDebug("UnifiPGW", "Streams: " . json_encode($streams), 0);
						$addValue['create'] = array(
							'moduleID'      => '{F78D1159-D735-D23A-0A97-69F07962BB89}',
							'configuration' => [
								'ID'	=> isset( $camera[ 'id' ] ) ? $camera[ 'id' ] : '',
								'DeviceType' => 'Camera'								
							],
							'name' => $camera[ 'name' ]
						);
							if (isset($streams['high'])) {
								$urlStream = $streams['high'];
								if (isset($urlStream)) {
									$addValue['create']['configuration']['StreamHigh'] = True;
								}
							}
							if (isset($streams['medium'])) {
								$urlStream = $streams['medium'];
								if (isset($urlStream)) {
									$addValue['create']['configuration']['StreamMedium'] = True;
								}
							}
							if (isset($streams['low'])) {
								$urlStream = $streams['low'];
								if (isset($urlStream)) {
									$addValue['create']['configuration']['StreamLow'] = True;
								}
							}
					}
					$value[] = $addValue;
				}
			}
            $sensors = $this->getApiData( '/sensors/' );
            if ( is_array( $sensors ) && isset( $sensors ) ) {
                usort( $sensors, function ( $a, $b ) {
                return $a[ 'name' ]>$b[ 'name' ];
                });
                foreach ( $sensors as $sensor )
                {
                   // Vape/Air-Quality-Sensor am Geraetetyp erkennen (z.B. "UP-AirQuality"), sonst UP-Sense
                   $sensorDeviceType = (stripos($sensor['type'] ?? '', 'air') !== false) ? 'UP-AirQuality' : 'UP-Sense';
                   $addValue = array(
                        'Name'	=>$sensor[ 'name' ],
                        'Type'	=>$sensor[ 'type' ] ?? $sensor[ 'modelKey' ],
						'State' =>$sensor['state'],
                        'ID'		=>isset( $sensor[ 'id' ] ) ? $sensor[ 'id' ] : 'missing' ,
                        'instanceID'	=>$this->getInstanceIDForGuid( $sensor[ 'id' ], '{F78D1159-D735-D23A-0A97-69F07962BB89}' )
                        );
                        if (isset($sensor['id']) && !empty($sensor['id'])) {
                            $addValue['create'] = array(
                            'moduleID'      => '{F78D1159-D735-D23A-0A97-69F07962BB89}',
                            'configuration' => [
                                'ID'	=> isset( $sensor[ 'id' ] ) ? $sensor[ 'id' ] : '',
								'DeviceType' => $sensorDeviceType
                            ],
                            'name' => $sensor[ 'name' ]
                            );
                        }
                    $value[] = $addValue;
                    }
                }
				#https://192.168.178.1/proxy/protect/v1/chimes
				$chimes = $this->getApiData( '/chimes/' );
				if ( is_array( $chimes ) && isset( $chimes ) ) {
					usort( $chimes, function ( $a, $b ) {
					return $a[ 'name' ]>$b[ 'name' ];
					});
					foreach ( $chimes as $chime )
					{
					$addValue = array(
							'Name'	=>$chime[ 'name' ],
							'Type'	=>$chime[ 'modelKey' ],
							'State' =>$chime['state'],
							'ID'		=>isset( $chime[ 'id' ] ) ? $chime[ 'id' ] : 'missing' ,                        
							'instanceID'	=>$this->getInstanceIDForGuid( $chime[ 'id' ], '{F78D1159-D735-D23A-0A97-69F07962BB89}' )
							);
							if (isset($chime['id']) && !empty($chime['id'])) {
								$addValue['create'] = array(
								'moduleID'      => '{F78D1159-D735-D23A-0A97-69F07962BB89}',
								'configuration' => [
									'ID'	=> isset( $chime[ 'id' ] ) ? $chime[ 'id' ] : '',
									'DeviceType' => 'Chime'
								],
								'name' => $chime[ 'name' ]
								);
							}
						$value[] = $addValue;
						}
					}
				#https://192.168.178.1/proxy/protect/v1/lights
				$lights = $this->getApiData( '/lights/' );
				if ( is_array( $lights ) && isset( $lights ) ) {
					usort( $lights, function ( $a, $b ) {
					return $a[ 'name' ]>$b[ 'name' ];
					});
					foreach ( $lights as $light )
					{
					$addValue = array(
							'Name'	=>$light[ 'name' ],
							'Type'	=>$light[ 'modelKey' ],
							'State' =>$light['state'],
							'ID'		=>isset( $light[ 'id' ] ) ? $light[ 'id' ] : 'missing' ,                        
							'instanceID'	=>$this->getInstanceIDForGuid( $light[ 'id' ], '{F78D1159-D735-D23A-0A97-69F07962BB89}' )
							);
							if (isset($light['id']) && !empty($light['id'])) {
								$addValue['create'] = array(
								'moduleID'      => '{F78D1159-D735-D23A-0A97-69F07962BB89}',
								'configuration' => [
									'ID'	=> isset( $light[ 'id' ] ) ? $light[ 'id' ] : '',
									'DeviceType' => 'Light'
								],
								'name' => $light[ 'name' ]
								);
							}
						$value[] = $addValue;
						}
					}
				#https://192.168.178.1/proxy/protect/integration/v1/speakers
				$speakers = $this->getApiData( '/speakers/' );
				if ( is_array( $speakers ) && isset( $speakers ) ) {
					usort( $speakers, function ( $a, $b ) {
					return $a[ 'name' ]>$b[ 'name' ];
					});
					foreach ( $speakers as $speaker )
					{
					$addValue = array(
							'Name'	=>$speaker[ 'name' ],
							'Type'	=>$speaker[ 'modelKey' ],
							'State' =>$speaker['state'],
							'ID'		=>isset( $speaker[ 'id' ] ) ? $speaker[ 'id' ] : 'missing' ,
							'instanceID'	=>$this->getInstanceIDForGuid( $speaker[ 'id' ], '{F78D1159-D735-D23A-0A97-69F07962BB89}' )
							);
							if (isset($speaker['id']) && !empty($speaker['id'])) {
								$addValue['create'] = array(
								'moduleID'      => '{F78D1159-D735-D23A-0A97-69F07962BB89}',
								'configuration' => [
									'ID'	=> isset( $speaker[ 'id' ] ) ? $speaker[ 'id' ] : '',
									'DeviceType' => 'Speaker'
								],
								'name' => $speaker[ 'name' ]
								);
							}
						$value[] = $addValue;
						}
					}
			$this->SendDebug("UnifiPGW", "getDevicesConfig: " . json_encode($value), 0);
            return $value;
    	}
	   private function getInstanceIDForGuid( $id, $guid )
		{
			$instanceIDs = IPS_GetInstanceListByModuleID( $guid );
			foreach ( $instanceIDs as $instanceID ) {
				if ( IPS_GetProperty( $instanceID, 'ID' ) == $id ) {
					$instance=IPS_GetInstance($instanceID);
					if ($instance['ConnectionID']==$this->InstanceID) {
						return $instanceID;
					}
				}
			}
			return 0;
		}

	/***** inoffizielle API (https://github.com/uilibs/uiprotect) */

    public function RequestAction(string $ident, mixed $value): void
    {
        $this->SendDebug("UnifiPGW", "RequestAction: " . $ident, 0);
        switch ($ident) {
            case 'TestAccess':
                $this->TestAccess();
                break;
            default:
                $this->SendDebug("UnifiPGW", "RequestAction: unbekannter Ident " . $ident, 0);
                break;
        }
    }

    // Formular-Button: prueft den Zugriff auf die oeffentliche API (API-Key) und den Login
    // der inoffiziellen API (lokaler Benutzer) und zeigt das Ergebnis als Popup an
    private function TestAccess(): void
    {
        $txt = $this->Translate('Public API') . PHP_EOL;

        $APIKey = $this->ReadPropertyString('APIKey');
        if ($APIKey != '') {
            $version = $this->getApiData('/meta/info');
            if ($this->GetStatus() != IS_ACTIVE || is_array($version) == false) {
                $txt .= $this->Translate('unable to access with API key') . PHP_EOL;
            } else {
                $txt .= $this->Translate('Access to public API successful') . PHP_EOL;
            }
        } else {
            $txt .= $this->Translate('not configured');
        }

        $txt .= PHP_EOL;
        $txt .= $this->Translate('Unofficial API') . PHP_EOL;
        if ($this->privApi_enabled()) {
            // Gespeicherten Token verwerfen, damit wirklich der Login mit den
            // hinterlegten Zugangsdaten getestet wird und nicht ein alter Token
            $this->WriteAttributeString('localToken', '');
            $data = $this->privApi_getCameras();
            $cams = is_string($data) ? @json_decode($data, true) : false;
            if ($data == false || !is_array($cams)) {
                $txt .= $this->Translate('unable to access local account') . PHP_EOL;
            } else {
                $txt .= $this->Translate('Login successful') . ', ' . count($cams) . ' ' . $this->Translate('registered cameras found') . PHP_EOL;
            }
        } else {
            $txt .= $this->Translate('not configured');
        }

        $this->UpdateFormField('MessagePopup_text', 'caption', $txt);
        $this->UpdateFormField('MessagePopup', 'visible', true);
    }

    private function build_header($headerfields)
    {
        $header = [];
        foreach ($headerfields as $key => $value) {
            $header[] = $key . ': ' . $value;
        }
        return $header;
    }

    private function privApi_enabled()
    {
        if (!$this->ReadPropertyBoolean('privApiActive')) {
            return false;
        }
        $localUser = $this->ReadPropertyString('localUser');
        $localPassword = $this->ReadPropertyString('localPassword');

        return $localUser != '' && $localPassword != '';
    }

    private function privApi_login()
    {
        $host = $this->ReadPropertyString('ServerAddress');
        $localUser = $this->ReadPropertyString('localUser');
        $localPassword = $this->ReadPropertyString('localPassword');

        $this->WriteAttributeString('localToken', '');

        if ($this->privApi_enabled() == false) {
            return false;
        }

        $url = 'https://' . $host . '/api/auth/login';

        $headerfields = [
            'Accept'       => 'application/json',
            'Content-Type' => 'application/json',
        ];
        $header = $this->build_header($headerfields);

        // Das Passwort darf niemals im Debug landen
        $this->SendDebug("UnifiPGW", "privApi_login: http-POST, url=" . $url . ", user=" . $localUser, 0);

        $postfields = [
            'username'   => $localUser,
            'password'   => $localPassword,
            'rememberMe' => true,
        ];
        $postdata = json_encode($postfields, JSON_UNESCAPED_UNICODE);

        $responseHeaders = [];

        $curl_opts = [
            CURLOPT_HTTPHEADER     => $header,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $postdata,
            CURLOPT_TIMEOUT        => 30,
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_SSL_VERIFYHOST => false,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HEADER         => true,
            CURLOPT_HEADERFUNCTION => function ($ch, $line) use (&$responseHeaders)
            {
                $p = explode(':', $line, 2);
                if (count($p) === 2) {
                    $responseHeaders[strtolower(trim($p[0]))][] = trim($p[1]);
                }
                return strlen($line);
            },
        ];

        $time_start = microtime(true);

        $ch = curl_init($url);
        curl_setopt_array($ch, $curl_opts);
        $response = curl_exec($ch);
        $cerrno = curl_errno($ch);
        $cerror = $cerrno ? curl_error($ch) : '';
        $httpcode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curl_info = curl_getinfo($ch);
        if (IPS_GetKernelVersion() < 8.5) {
            curl_close($ch);
        }

        $duration = round(microtime(true) - $time_start, 2);
        // Antwort nicht im Klartext loggen: Header und Body enthalten Token/Cookie
        $this->SendDebug("UnifiPGW", "privApi_login: errno=" . $cerrno . ", httpcode=" . $httpcode . ", duration=" . $duration . "s", 0);

        if ($cerrno) {
            $this->SendDebug("UnifiPGW", "privApi_login: Curl error " . $cerrno . " (" . $cerror . ")", 0);
            $this->SetStatus(201); // Set status to error
            return false;
        }

        $csrf = '';
        $cookie = '';
        $expiration = 0;

        // CSRF-Token und Token-Cookie aus der Antwort uebernehmen
        if (empty($responseHeaders['x-csrf-token']) == false) {
            $csrf = end($responseHeaders['x-csrf-token']);
        }
        if (empty($responseHeaders['set-cookie']) == false) {
            foreach ($responseHeaders['set-cookie'] as $sc) {
                $pair = explode(';', $sc, 2)[0];           // "TOKEN=eyJ..."
                $name = trim(explode('=', $pair, 2)[0]);
                if ($name === 'TOKEN' || $name === 'UOS_TOKEN') {
                    $cookie = trim($pair);
                }
            }
        }
        if (empty($responseHeaders['x-token-expire-time']) == false) {
            $expiration = (int) end($responseHeaders['x-token-expire-time']);
            $expiration = intdiv($expiration, 1000);

            // Sicherheitsmarge, damit der Token rechtzeitig erneuert wird
            $expiration -= 60;
        }

        // Token/Cookie sind Zugangsdaten und werden nur als Vorhanden/Fehlt geloggt
        $this->SendDebug("UnifiPGW", "privApi_login: cookie=" . ($cookie !== '' ? 'vorhanden' : 'FEHLT') . ", csrf=" . ($csrf !== '' ? 'vorhanden' : 'FEHLT') . ", expiration=" . ($expiration ? date('d.m.Y H:i:s', $expiration) : '-'), 0);

        if ($cookie == '' || $csrf == '') {
            $this->SendDebug("UnifiPGW", "privApi_login: Cookie und/oder CSRF-Token nicht in der Antwort gefunden", 0);
            $this->SetStatus(201);
            return false;
        }

        $jtoken = [
            'csrf'       => $csrf,
            'cookie'     => $cookie,
            'expiration' => $expiration,
        ];

        $this->WriteAttributeString('localToken', json_encode($jtoken));

        return $jtoken;
    }

    private function privApi_getToken()
    {
        $jtoken = @json_decode($this->ReadAttributeString('localToken'), true);

        if (empty($jtoken['csrf']) || empty($jtoken['cookie'])) {
            $this->SendDebug("UnifiPGW", "privApi_getToken: kein gespeicherter Token", 0);
            $jtoken = false;
        } else {
            $expiration = $jtoken['expiration'] ?? 0;
            if ($expiration < time()) {
                $this->SendDebug("UnifiPGW", "privApi_getToken: Token abgelaufen", 0);
                $jtoken = false;
            }
        }

        if ($jtoken == false && $this->privApi_login() == false) {
            return false;
        }

        $jtoken = @json_decode($this->ReadAttributeString('localToken'), true);
        return $jtoken;
    }

    private function privApi_http(string $endpoint, string $method, array $postfields, bool $logBody = true, bool $setStatusOnError = true)
    {
        $host = $this->ReadPropertyString('ServerAddress');

        if ($this->privApi_enabled() == false) {
            return false;
        }

        $maxRetries = 3;
        $retry = 0;

        if (!IPS_SemaphoreEnter('UnifiProtectAPI', 500)) {
            $this->SendDebug("UnifiPGW", "privApi_http: Semaphore Timeout - Request abgebrochen", 0);
            return false;
        }

        $url = 'https://' . $host . '/proxy/protect/api' . $endpoint;
        $method = strtoupper($method);

        // Semaphore genau einmal betreten und einmal verlassen - das finally umschliesst
        // die komplette Retry-Schleife (vorher wurde es pro Durchlauf verlassen)
        try {
            do {
                $jtoken = $this->privApi_getToken();
                if ($jtoken == false) {
                    return false;
                }

                // Cookie und CSRF-Token sind Zugangsdaten und gehoeren nicht ins Debug
                $headerfields = [
                    'Accept'       => 'application/json',
                    'Content-Type' => 'application/json',
                    'Cookie'       => $jtoken['cookie'],
                    'X-CSRF-Token' => $jtoken['csrf'],
                ];
                $header = $this->build_header($headerfields);

                $this->SendDebug("UnifiPGW", "privApi_http: " . $method . " " . $url . ", Versuch " . ($retry + 1) . "/" . $maxRetries, 0);

                $postdata = '';
                if (empty($postfields) == false) {
                    $postdata = json_encode($postfields, JSON_UNESCAPED_UNICODE);
                    $this->SendDebug("UnifiPGW", "privApi_http: postdata=" . $postdata, 0);
                }

                $curl_opts = [
                    CURLOPT_CUSTOMREQUEST  => $method,
                    CURLOPT_HTTPHEADER     => $header,
                    CURLOPT_SSL_VERIFYPEER => false,
                    CURLOPT_SSL_VERIFYHOST => false,
                    CURLOPT_TIMEOUT        => 30,
                    CURLOPT_RETURNTRANSFER => true,
                    CURLOPT_HEADER         => true,
                ];

                if ($postdata !== '') {
                    $curl_opts[CURLOPT_POSTFIELDS] = $postdata;
                }

                $time_start = microtime(true);

                $ch = curl_init($url);
                curl_setopt_array($ch, $curl_opts);
                $response = curl_exec($ch);
                $cerrno = curl_errno($ch);
                $cerror = $cerrno ? curl_error($ch) : '';
                $httpcode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
                $curl_info = curl_getinfo($ch);
                if (IPS_GetKernelVersion() < 8.5) {
                    curl_close($ch);
                }

                $duration = round(microtime(true) - $time_start, 2);
                $this->SendDebug("UnifiPGW", "privApi_http: errno=" . $cerrno . ", httpcode=" . $httpcode . ", duration=" . $duration . "s", 0);

                if ($cerrno) {
                    $this->SendDebug("UnifiPGW", "privApi_http: Curl error " . $cerrno . " (" . $cerror . ")", 0);
                    $this->SetStatus(201); // Set status to error
                    return false;
                }

                $header_size = $curl_info['header_size'];
                $body = substr($response, $header_size);
                // Antworten mit moeglichen Zugangsdaten (z.B. Automations) nicht im Klartext loggen
                $this->SendDebug("UnifiPGW", "privApi_http: body=" . ($logBody ? $body : '[' . strlen($body) . ' Bytes, nicht geloggt]'), 0);

                if ($httpcode == 401) {
                    $this->SendDebug("UnifiPGW", "privApi_http: Request abgelehnt, neuer Versuch mit frischem Token", 0);
                    $this->WriteAttributeString('localToken', '');
                } elseif ($httpcode == 429) {
                    $this->SendDebug("UnifiPGW", "privApi_http: Rate Limit erreicht, warte 1s", 0);
                    usleep(1000000);
                } elseif ($httpcode == 200) {
                    return $body;
                } else {
                    $this->SendDebug("UnifiPGW", "privApi_http: Request fehlgeschlagen", 0);
                    if ($setStatusOnError) {
                        $this->SetStatus($httpcode);
                    }
                    return false;
                }
                $retry++;
            } while ($retry < $maxRetries);
        } finally {
            IPS_SemaphoreLeave('UnifiProtectAPI');
        }
        $this->SendDebug("UnifiPGW", "privApi_http: mehr als " . $maxRetries . " Versuche, Abbruch", 0);
        return false;
    }

    private function privApi_getCameras()
    {
        if ($this->privApi_enabled() == false) {
            return false;
        }

        $body = $this->privApi_http('/cameras', 'GET', []);
        if ($body == false) {
            return false;
        }
        if (empty($body)) {
            $this->SendDebug("UnifiPGW", "privApi_getCameras: keine Kameras gefunden", 0);
            return false;
        }

        return $body;
    }

    private static $privApi_privacy_zone_name = 'symcon_privacy';

    private function privApi_getCamera(string $deviceId)
    {
        $body = $this->privApi_http('/cameras/' . $deviceId, 'GET', []);
        if ($body == false) {
            return false;
        }
        if (empty($body)) {
            $this->SendDebug("UnifiPGW", "privApi_getCamera: Kamera nicht gefunden", 0);
            return false;
        }

        $cam = json_decode($body, true);
        if (!is_array($cam)) {
            return false;
        }

        $privacyEnabled = false;
        if (empty($cam['featureFlags']['hasPrivacyMask']) == false) {
            $zones = isset($cam['privacyZones']) ? array_values($cam['privacyZones']) : [];
            foreach (array_values($zones) as $i => $z) {
                if (($z['name'] ?? null) === self::$privApi_privacy_zone_name) {
                    $privacyEnabled = true;
                    break;
                }
            }
        }
        $cam['privacyEnabled'] = $privacyEnabled;

        return $cam;
    }

    /**
     * Automations ("Alarm Manager") mit Webhook-Trigger ueber die inoffizielle API lesen - die
     * offizielle API kann Webhooks nur senden, aber nicht auflisten. Zurueckgegeben werden nur
     * Name, Webhook-ID und Aktiv-Status: die Aktionen einer Automation koennen URLs und
     * Zugangsdaten enthalten und verlassen das Gateway nicht (auch nicht ins Debug).
     */
    private function privApi_getWebhookAutomations()
    {
        $body = $this->privApi_http('/automations', 'GET', [], false);
        if ($body == false) {
            return false;
        }
        $list = json_decode($body, true);
        if (!is_array($list)) {
            return false;
        }
        $result = [];
        foreach ($list as $automation) {
            if (!is_array($automation) || !empty($automation['deleted'])) {
                continue;
            }
            foreach (($automation['conditions'] ?? []) as $entry) {
                $condition = is_array($entry) ? ($entry['condition'] ?? null) : null;
                if (is_array($condition) && ($condition['source'] ?? '') === 'webhook' && !empty($condition['value'])) {
                    $result[] = [
                        'name'      => (string) ($automation['name'] ?? $condition['value']),
                        'webhookId' => (string) $condition['value'],
                        'enabled'   => (bool) ($automation['enable'] ?? false),
                    ];
                }
            }
        }
        usort($result, function ($a, $b) {
            return strcasecmp($a['name'], $b['name']);
        });
        $this->SendDebug("UnifiPGW", "privApi_getWebhookAutomations: " . count($result) . " Automation(s) mit Webhook-Trigger", 0);
        return $result;
    }

    /**
     * Preset-Namen einer PTZ-Kamera ueber die inoffizielle API. Die offizielle API kennt nur
     * Slots ohne Namen. Die Position (Motorschritte) braucht die Patrol-Logik der Kamera-Instanz
     * fuer die Erkennung manueller Steuerung; in die Kachel gelangt sie nicht.
     * Liefert false bei einem Fehler, [] wenn keine Presets vorhanden sind.
     */
    private function privApi_getPtzPresets(string $deviceId)
    {
        if ($this->privApi_enabled() == false || $deviceId === '') {
            return false;
        }
        // 404 heisst hier "Kamera ohne Preset-Endpunkt", nicht "Gateway gestoert"
        $body = $this->privApi_http('/cameras/' . rawurlencode($deviceId) . '/ptz/preset', 'GET', [], true, false);
        if ($body === false) {
            return false;
        }
        $list = json_decode((string)$body, true);
        if (!is_array($list)) {
            return [];
        }
        if (array_key_exists('slot', $list)) {
            $list = [$list];
        }
        $result = [];
        foreach ($list as $preset) {
            if (!is_array($preset) || !isset($preset['slot']) || !is_numeric($preset['slot'])) {
                continue;
            }
            $result[] = [
                'slot' => (int)$preset['slot'],
                'name' => trim((string)($preset['name'] ?? '')),
                'ptz'  => $this->privApi_steps($preset['ptz'] ?? null),
            ];
        }
        $this->SendDebug("UnifiPGW", "privApi_getPtzPresets: " . json_encode($result), 0);
        return $result;
    }

    // {pan, tilt, zoom} in Motorschritten oder null, wenn ein Wert fehlt
    private function privApi_steps($ptz): ?array
    {
        if (!is_array($ptz)) {
            return null;
        }
        foreach (['pan', 'tilt', 'zoom'] as $axis) {
            if (!isset($ptz[$axis]) || !is_numeric($ptz[$axis])) {
                return null;
            }
        }
        return ['pan' => (int)$ptz['pan'], 'tilt' => (int)$ptz['tilt'], 'zoom' => (int)$ptz['zoom']];
    }

    /**
     * Zustand fuer die Patrol-Logik: Bewegung, Smart Detection, Auto-Tracking und optional die
     * Live-Position. known=false bei Fehlern - die Kamera-Instanz haelt dann an (fail-safe).
     * Die Bezeichnung des Tracking-Flags haengt von der Firmware ab, daher alle drei Varianten.
     */
    private function privApi_getPatrolState(string $deviceId, bool $withPosition): array
    {
        $state = [
            'known'           => false,
            'connected'       => false,
            'motion'          => false,
            'smart'           => false,
            'lastMotion'      => 0,
            'tracking'        => false,
            'trackingCapable' => false,
            'returnHomeMs'    => null,
            'position'        => null,
        ];
        if ($this->privApi_enabled() == false || $deviceId === '') {
            return $state;
        }
        $body = $this->privApi_http('/cameras/' . rawurlencode($deviceId), 'GET', [], false, false);
        $cam = $body === false ? null : json_decode((string)$body, true);
        if (is_array($cam) && !empty($cam['id'])) {
            $state['known'] = true;
            $state['connected'] = ($cam['state'] ?? '') === 'CONNECTED';
            $state['motion'] = !empty($cam['isMotionDetected']);
            $state['smart'] = !empty($cam['isSmartDetected']);
            $state['lastMotion'] = is_numeric($cam['lastMotion'] ?? null) ? (int)$cam['lastMotion'] : 0;
            $state['tracking'] = !empty($cam['isAutoTracking']) || !empty($cam['isPtzAutoTracking']) || !empty($cam['isTracking']);
            $state['trackingCapable'] = !empty($cam['smartDetectSettings']['autoTrackingObjectTypes']);
            $returnHome = $cam['ptz']['returnHomeAfterInactivityMs'] ?? null;
            $state['returnHomeMs'] = is_numeric($returnHome) ? (int)$returnHome : null;
        }
        if ($withPosition) {
            $state['position'] = $this->privApi_getPtzPosition($deviceId);
        }
        return $state;
    }

    // Live-Position in Motorschritten (gleiches Koordinatensystem wie die Presets)
    private function privApi_getPtzPosition(string $deviceId): ?array
    {
        $body = $this->privApi_http('/cameras/' . rawurlencode($deviceId) . '/ptz/position', 'GET', [], false, false);
        $data = $body === false ? null : json_decode((string)$body, true);
        return is_array($data) ? $this->privApi_steps($data['steps'] ?? null) : null;
    }

    // HomeView der Kamera; dorthin faehrt Protect nach einer Tracking-Sitzung von selbst
    private function privApi_getPtzHome(string $deviceId): ?array
    {
        if ($this->privApi_enabled() == false || $deviceId === '') {
            return null;
        }
        $body = $this->privApi_http('/cameras/' . rawurlencode($deviceId) . '/ptz/home', 'GET', [], false, false);
        $data = $body === false ? null : json_decode((string)$body, true);
        return is_array($data) ? $this->privApi_steps($data['ptz'] ?? null) : null;
    }

    /**
     * Auto-Tracking ein- (Objekttypen) oder ausschalten ([]). zoom null laesst die Einstellung
     * der Kamera unveraendert und wird nur beim Einschalten gesendet.
     */
    /**
     * "Rueckkehr zur Ausgangsposition" (ptz.returnHomeAfterInactivityMs) setzen; null schaltet sie ab.
     * Ist sie kuerzer als die Verweildauer, faehrt die Kamera sonst mitten im Halt auf Home.
     */
    private function privApi_setReturnHome(string $deviceId, ?int $ms): bool
    {
        if ($this->privApi_enabled() == false || $deviceId === '') {
            return false;
        }
        $ret = $this->privApi_http('/cameras/' . rawurlencode($deviceId), 'PATCH', ['ptz' => ['returnHomeAfterInactivityMs' => $ms]], false, false);
        $this->SendDebug("UnifiPGW", "privApi_setReturnHome: ms=" . json_encode($ms) . ", ok=" . ($ret !== false ? 'true' : 'false'), 0);
        return $ret !== false;
    }

    private function privApi_setAutoTracking(string $deviceId, array $types, ?bool $zoom): bool
    {
        if ($this->privApi_enabled() == false || $deviceId === '') {
            return false;
        }
        $types = array_values(array_unique(array_intersect($types, ['person', 'vehicle'])));
        $settings = ['autoTrackingObjectTypes' => $types];
        if (!empty($types) && $zoom !== null) {
            $settings['autoTrackingWithZoom'] = $zoom;
        }
        $ret = $this->privApi_http('/cameras/' . rawurlencode($deviceId), 'PATCH', ['smartDetectSettings' => $settings], false, false);
        $this->SendDebug("UnifiPGW", "privApi_setAutoTracking: types=" . json_encode($types) . ", ok=" . ($ret !== false ? 'true' : 'false'), 0);
        return $ret !== false;
    }

    // Sensor ueber die inoffizielle API lesen: liefert u.a. das airQuality-Objekt des
    // UP-AirQuality (aqi, vape, tvoc, voc, co2, pm*, nox), das die Integration API nicht bereitstellt
    private function privApi_getSensor(string $deviceId)
    {
        $body = $this->privApi_http('/sensors/' . $deviceId, 'GET', []);
        if ($body == false) {
            return false;
        }
        if (empty($body)) {
            $this->SendDebug("UnifiPGW", "privApi_getSensor: Sensor nicht gefunden", 0);
            return false;
        }
        $sensor = json_decode($body, true);
        return is_array($sensor) ? $sensor : false;
    }

    private function privApi_setRecordingMode(string $deviceId, string $recordingMode)
    {
        $this->SendDebug("UnifiPGW", "privApi_setRecordingMode: deviceId=" . $deviceId . ", recordingMode=" . $recordingMode, 0);

        $cam = $this->privApi_getCamera($deviceId);
        if ($cam == false) {
            $ret = [
                'msg'    => 'not found',
                'status' => false,
            ];
            $this->SendDebug("UnifiPGW", "privApi_setRecordingMode: ret=" . json_encode($ret), 0);
            return $ret;
        }

        $prev = [
            'recordingMode' => $cam['recordingSettings']['mode'] ?? '',
        ];

        if (($cam['recordingSettings']['mode'] ?? null) === $recordingMode) {
            $ret = [
                'msg'    => 'unchanged',
                'status' => true,
            ];
            $this->SendDebug("UnifiPGW", "privApi_setRecordingMode: ret=" . json_encode($ret), 0);
            return $ret;
        }

        $postfields = [
            'recordingSettings' => [
                'mode' => $recordingMode,
            ],
        ];
        $buf = $this->privApi_http('/cameras/' . $deviceId, 'PATCH', $postfields);
        if ($buf == false) {
            $ret = [
                'prev'   => $prev,
                'msg'    => 'patch failed',
                'status' => false,
            ];
            $this->SendDebug("UnifiPGW", "privApi_setRecordingMode: ret=" . json_encode($ret), 0);
            return $ret;
        }

        $ret = [
            'prev'   => $prev,
            'msg'    => 'succeed',
            'status' => true,
        ];
        $this->SendDebug("UnifiPGW", "privApi_setRecordingMode: ret=" . json_encode($ret), 0);
        return $ret;
    }

    private function privApi_setPrivacy(string $deviceId, bool $enabled, ?int $micVolume = null, ?string $recordingMode = null)
    {
        $this->SendDebug("UnifiPGW", "privApi_setPrivacy: deviceId=" . $deviceId . ", enabled=" . ($enabled ? 'true' : 'false') . ", micVolume=" . $micVolume . ", recordingMode=" . $recordingMode, 0);

        $cam = $this->privApi_getCamera($deviceId);
        if ($cam == false) {
            $ret = [
                'msg'    => 'not found',
                'status' => false,
            ];
            $this->SendDebug("UnifiPGW", "privApi_setPrivacy: ret=" . json_encode($ret), 0);
            return $ret;
        }

        if (empty($cam['featureFlags']['hasPrivacyMask'])) {
            $ret = [
                'msg'    => 'privacy zones are not supported',
                'status' => false,
            ];
            $this->SendDebug("UnifiPGW", "privApi_setPrivacy: ret=" . json_encode($ret), 0);
            return $ret;
        }

        $zones = isset($cam['privacyZones']) ? array_values($cam['privacyZones']) : [];

        $idx = null;
        foreach (array_values($zones) as $i => $z) {
            if (($z['name'] ?? null) === self::$privApi_privacy_zone_name) {
                $idx = $i;
                break;
            }
        }

        $prev = [
            'enabled'         => ($idx !== null),
            'micVolume'       => (int) ($cam['micVolume'] ?? 0),
            'recordingMode'   => $cam['recordingSettings']['mode'] ?? '',
        ];

        $postfields = [];

        if ($enabled) {
            if ($idx === null) {
                $id = 0;
                if (count($zones) > 0) {
                    $last = end($zones);
                    $id = (int) $last['id'] + 1;
                }
                $zones[] = [
                    'id'     => $id,
                    'name'   => self::$privApi_privacy_zone_name,
                    'color'  => '#85BCEC',
                    'points' => [[0, 0], [1, 0], [1, 1], [0, 1]],
                ];
                $postfields['privacyZones'] = $zones;
            }
        } else {
            if ($idx !== null) {
                unset($zones[$idx]);
                $postfields['privacyZones'] = array_values($zones);
            }
        }

        // Nur Werte patchen, die sich tatsaechlich AENDERN (vorher war der Vergleich invertiert
        // und die Werte wurden nur mitgeschickt, wenn sie bereits identisch waren)
        if ($micVolume !== null) {
            $micVolume = max(0, min(100, (int) $micVolume));
            if (!isset($cam['micVolume']) || (int) $cam['micVolume'] !== $micVolume) {
                $postfields['micVolume'] = $micVolume;
            }
        }
        if ($recordingMode !== null) {
            if (!isset($cam['recordingSettings']['mode']) || $cam['recordingSettings']['mode'] !== $recordingMode) {
                $postfields['recordingSettings'] = ['mode' => $recordingMode];
            }
        }

        if (count($postfields) === 0) {
            $ret = [
                'msg'    => 'unchanged',
                'status' => true,
            ];
            $this->SendDebug("UnifiPGW", "privApi_setPrivacy: ret=" . json_encode($ret), 0);
            return $ret;
        }

        $buf = $this->privApi_http('/cameras/' . $deviceId, 'PATCH', $postfields);
        if ($buf == false) {
            $ret = [
                'prev'   => $prev,
                'msg'    => 'patch failed',
                'status' => false,
            ];
            $this->SendDebug("UnifiPGW", "privApi_setPrivacy: ret=" . json_encode($ret), 0);
            return $ret;
        }

        $ret = [
            'prev'   => $prev,
            'msg'    => 'succeed',
            'status' => true,
        ];
        $this->SendDebug("UnifiPGW", "privApi_setPrivacy: ret=" . json_encode($ret), 0);
        return $ret;
    }
}
