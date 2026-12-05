<?php

declare(strict_types=1);

require_once __DIR__ . '/../libs/UnifiProtectTile.php';

	class UnifiProtectDevice extends IPSModuleStrict
	{
		use UnifiProtectTile;

		// Fallback-Abfrageintervall in Sekunden: faengt verpasste WebSocket-Updates ab (Downtime etc.)
		private const FALLBACK_SYNC_SEC = 3600;

		private static $privApi_delay = 10 * 1000;

		// Feste Position: die Preset-Variable wird auch ausserhalb von ApplyChanges gepflegt
		private const PRESET_POSITION = 202;

		public function Create() : void
		{
			//Never delete this line!
			parent::Create();
			$this->SetVisualizationType(defined('INSTANCE_VISUALIZATION_TYPE_HTML') ? constant('INSTANCE_VISUALIZATION_TYPE_HTML') : 1);
			$this->RegisterPropertyString( 'DeviceType', 'Camera' );
			$this->RegisterPropertyString( 'ID', '' );
			$this->RegisterPropertyString( 'TileName', '' );
			$this->RegisterPropertyBoolean( 'StreamLow', false );
			$this->RegisterPropertyBoolean( 'StreamMedium', false );
			$this->RegisterPropertyBoolean( 'StreamHigh', false );
			$this->RegisterPropertyBoolean( 'Active', true );
			$this->RegisterPropertyBoolean( 'SnapshotTimerActive', false );
			$this->RegisterPropertyInteger( 'SnapshotTimer', 0 );
			// Fremdkameras (z.B. ONVIF) liefern teils keinen Snapshot; die API meldet das
			// nur als unspezifischen Fehler, daher per Option abschaltbar
			$this->RegisterPropertyBoolean( 'SnapshotDisabled', false );
			$this->RegisterPropertyBoolean( 'IDAnzeigen', false );
			$this->RegisterPropertyBoolean( 'Temperature', false );
			$this->RegisterPropertyBoolean( 'Humidity', false );
			$this->RegisterPropertyBoolean( 'Illuminance', false );
			$this->RegisterPropertyBoolean( 'Motion', false );
			// UP-AirQuality (Vape Detection & Air Quality Sensor)
			$this->RegisterPropertyBoolean( 'AQI', false );
			$this->RegisterPropertyBoolean( 'Vape', false );
			$this->RegisterPropertyBoolean( 'TVOC', false );
			$this->RegisterPropertyBoolean( 'VOC', false );
			$this->RegisterPropertyBoolean( 'CO2', false );
			$this->RegisterPropertyBoolean( 'PM1', false );
			$this->RegisterPropertyBoolean( 'PM25', false );
			$this->RegisterPropertyBoolean( 'PM4', false );
			$this->RegisterPropertyBoolean( 'PM10', false );
			$this->RegisterPropertyBoolean( 'NOX', false );
			// Einzeln aktivierbare Funktionen der inoffiziellen API (Kamera)
			$this->RegisterPropertyBoolean( 'privPrivacy', false );
			$this->RegisterPropertyBoolean( 'privRecordingMode', false );
			// PTZ-Presets: Anfahren ueber die offizielle API, Namen aus der inoffiziellen API
			// oder aus der manuellen Liste
			$this->RegisterPropertyBoolean( 'ptzPresets', false );
			$this->RegisterPropertyString( 'ptzPresetList', '[]' );
			$this->RegisterAttributeString( 'ptzPresetOptions', '[]' );
			$this->RegisterAttributeString( 'ptzMissingSlots', '[]' );
			$this->RegisterAttributeBoolean( 'supportFullHDSnapshot', false );
			$this->RegisterAttributeString( 'prevValues4Privacy', '' );
			$this->RegisterTimer( 'Collect Data', 0, "UNIFIPDV_getData(\$_IPS['TARGET']);" );
			$this->RegisterTimer( 'Update Snapshot', 0, "UNIFIPDV_updateSnapshot(\$_IPS['TARGET']);" );
			$this->RegisterTimer('UpdatePrivApi', 0, 'IPS_RequestAction(' . $this->InstanceID . ', "UpdatePrivApi", "");');
		}

		public function Destroy(): void
		{
			//Never delete this line!
			parent::Destroy();
		}

		public function Migrate(string $JSONData): string
		{
			// Diese Zeile nicht entfernen
			parent::Migrate($JSONData);

			$data = json_decode($JSONData, true);
			// Frueher gab es die Sammel-Option use_privAPI; sie wird einmalig auf die
			// neuen Einzel-Optionen der Kamera uebertragen
			if (!empty($data['configuration']['use_privAPI'] ?? false)) {
				$data['configuration']['privPrivacy'] = true;
				$data['configuration']['privRecordingMode'] = true;
				return json_encode($data);
			}
			return '';
		}

		public function ApplyChanges(): void
		{
			//Never delete this line!
			parent::ApplyChanges();
			$this->SetVisualizationType(defined('INSTANCE_VISUALIZATION_TYPE_HTML') ? constant('INSTANCE_VISUALIZATION_TYPE_HTML') : 1);
			// Broadcasts vom Gateway schon im Kernel vorfiltern:
			// nur Pakete mit eigener Geraete-ID oder fullSync erreichen ReceiveData
			$filterID = $this->ReadPropertyString('ID');
			if ($filterID !== '') {
				$this->SetReceiveDataFilter('.*("Api":"fullSync"|"id":"' . preg_quote($filterID, '/') . '").*');
			} else {
				$this->SetReceiveDataFilter('.*"Api":"fullSync".*');
			}
			$vpos = 100;
			$this->MaintainVariable( 'Name', $this->Translate( 'Name' ), 3, [ 'PRESENTATION' => VARIABLE_PRESENTATION_VALUE_PRESENTATION, 'ICON'=> 'circle-info'], $vpos++, 1 );
			$this->MaintainVariable( 'ID', $this->Translate( 'ID' ), 3,[ 'PRESENTATION' => VARIABLE_PRESENTATION_VALUE_PRESENTATION, 'ICON'=> 'circle-info'], $vpos++, $this->ReadPropertyBoolean("IDAnzeigen") );
			$this->MaintainVariable( 'Model', $this->Translate( 'Model' ), 3, [ 'PRESENTATION' => VARIABLE_PRESENTATION_VALUE_PRESENTATION, 'ICON'=> 'circle-info'], $vpos++, 1 );
			
			$hasMic = in_array($this->ReadPropertyString('DeviceType'), ['Camera', 'Speaker']);
			$isSpeaker = $this->ReadPropertyString('DeviceType') == 'Speaker';
			$this->MaintainVariable( 'volume', $this->Translate( 'Volume' ), 1, [ 'PRESENTATION' => VARIABLE_PRESENTATION_SLIDER, 'MAX'=>100,'MIN'=>0,'STEP_SIZE'=>1,'USAGE_TYPE'=> 3, 'SUFFIX'=> ' %' , 'ICON'=> 'volume'], $vpos++, $isSpeaker);
			$this->MaintainVariable( 'micEnabled', $this->Translate( 'Is Microphone enabled' ), 0, [ 'PRESENTATION' => VARIABLE_PRESENTATION_VALUE_PRESENTATION, 'ICON'=> 'microphone-lines', 'OPTIONS' => '[{"Value":false,"Caption":"Aus","IconValue":"","IconActive":false,"ColorActive":true,"ColorValue":16077123},{"Value":true,"Caption":"An","IconValue":"","IconActive":false,"ColorActive":true,"ColorValue":1692672}]'], $vpos++, $hasMic);
			$this->MaintainVariable( 'micVolume', $this->Translate( 'Microphone Volume' ), 1, [ 'PRESENTATION' => VARIABLE_PRESENTATION_SLIDER, 'MAX'=>100,'MIN'=>1,'STEP_SIZE'=>1,'USAGE_TYPE'=> 3, 'SUFFIX'=> ' %' , 'ICON'=> 'volume-high'], $vpos++, $hasMic);
			$this->MaintainVariable( 'speakerStatus', $this->Translate( 'Speaker Status' ), 3, [ 'PRESENTATION' => VARIABLE_PRESENTATION_VALUE_PRESENTATION,
																				'OPTIONS'=> '[{"Value":"idle","Caption":"'.$this->Translate( 'Idle' ).'","IconActive":false,"IconValue":"","ColorActive":false,"ColorValue":-1},{"Value":"streaming","Caption":"'.$this->Translate( 'Streaming' ).'","IconActive":false,"IconValue":"","ColorActive":true,"ColorValue":65280},{"Value":"playing","Caption":"'.$this->Translate( 'Playing' ).'","IconActive":false,"IconValue":"","ColorActive":true,"ColorValue":65280},{"Value":"tts_playing","Caption":"'.$this->Translate( 'TTS Playing' ).'","IconActive":false,"IconValue":"","ColorActive":true,"ColorValue":65280},{"Value":"uploading","Caption":"'.$this->Translate( 'Uploading' ).'","IconActive":false,"IconValue":"","ColorActive":true,"ColorValue":16776960}]'
																				,'ICON'=> 'waveform-lines'], $vpos++, $isSpeaker);
			$this->MaintainVariable( 'speakerMode', $this->Translate( 'Speaker Mode' ), 3, [ 'PRESENTATION' => VARIABLE_PRESENTATION_VALUE_PRESENTATION,
																				'OPTIONS'=> '[{"Value":"listen","Caption":"'.$this->Translate( 'Listen' ).'","IconActive":false,"IconValue":"","ColorActive":false,"ColorValue":-1},{"Value":"talk","Caption":"'.$this->Translate( 'Talk' ).'","IconActive":false,"IconValue":"","ColorActive":false,"ColorValue":-1}]'
																				,'ICON'=> 'comment'], $vpos++, $isSpeaker);

			// Snapshot nur fuer Kameras und nur, wenn er nicht per Option deaktiviert wurde
			$snapshotEnabled = $this->ReadPropertyString('DeviceType') == 'Camera' && !$this->ReadPropertyBoolean('SnapshotDisabled');
			$this->MaintainVariable( 'snapshot', $this->Translate( 'Snapshot' ), 1, [ 'PRESENTATION' => VARIABLE_PRESENTATION_ENUMERATION,'LAYOUT'=> 2, 'OPTIONS'=>'[{"Caption":"Snapshot","Color":65280,"IconActive":false,"IconValue":"","Value":1}]', 'ICON'=> 'camera-polaroid'], $vpos++, $snapshotEnabled);

			$privPrivacy = $this->ReadPropertyBoolean('privPrivacy');
			$privRecording = $this->ReadPropertyBoolean('privRecordingMode');
			$is_camera = $this->ReadPropertyString('DeviceType') == 'Camera';

			$this->MaintainVariable('Privacy', $this->Translate('Privacy'), VARIABLETYPE_BOOLEAN, ['PRESENTATION' => VARIABLE_PRESENTATION_SWITCH], $vpos++, $is_camera && $privPrivacy);
			$recording_presentation = [
				'PRESENTATION' => VARIABLE_PRESENTATION_ENUMERATION,
				'OPTIONS'      => json_encode([
					['Value' => 'adaptive', 'Caption' => $this->Translate('adaptive'), 'IconValue' => '', 'IconActive' => false, 'Color' => -1 ],
					['Value' => 'always', 'Caption' => $this->Translate('always'), 'IconValue' => '', 'IconActive' => false, 'Color' => -1 ],
					['Value' => 'never', 'Caption' => $this->Translate('never'), 'IconValue' => '', 'IconActive' => false, 'Color' => -1 ],
					['Value' => 'schedule', 'Caption' => $this->Translate('schedule'), 'IconValue' => '', 'IconActive' => false, 'Color' => -1 ],
					['Value' => 'detections', 'Caption' => $this->Translate('detections'), 'IconValue' => '', 'IconActive' => false, 'Color' => -1 ],
				]),
			];
			$this->MaintainVariable('RecordingMode', $this->Translate('Recording mode'), VARIABLETYPE_STRING, $recording_presentation, $vpos++, $is_camera && $privRecording);
			$ptzEnabled = $this->ptzEnabled();
			$this->MaintainVariable('Preset', $this->Translate('Preset'), VARIABLETYPE_STRING, $this->ptzPresentation($this->ptzStoredPresets()), self::PRESET_POSITION, $ptzEnabled);

			if ($this->ReadPropertyString('DeviceType') == 'Camera') {
				$this->MaintainAction('micVolume', true);
				if ($snapshotEnabled) {
					$this->SetValue('snapshot', 1);
					$this->MaintainAction('snapshot', true);
				}
				if ($privPrivacy) {
					$this->MaintainAction('Privacy', true);
				}
				if ($privRecording) {
					$this->MaintainAction('RecordingMode', true);
				}
				if ($ptzEnabled) {
					$this->MaintainAction('Preset', true);
				}
				// Kachel: Verfuegbarkeit der privAPI-Funktionen nachziehen (null blendet sie aus)
				$this->TileUpdate([
					'privacy'       => $privPrivacy ? (bool)@$this->GetValue('Privacy') : null,
					'recordingMode' => $privRecording ? (string)@$this->GetValue('RecordingMode') : null,
					'presets'        => $ptzEnabled ? $this->ptzStoredPresets() : [],
					'presetsMissing' => $ptzEnabled ? $this->ptzMissingSlots() : []
				]);
			}

			if ($isSpeaker) {
				$this->MaintainAction('volume', true);
				$this->MaintainAction('micVolume', true);
				$this->MaintainAction('micEnabled', true);
			}
			$MedienID = @$this->GetIDForIdent('Snapshot');
			if (!$MedienID) {
				if ($snapshotEnabled) {
					$MediaID = IPS_CreateMedia(1);
					IPS_SetParent($MediaID, $this->InstanceID);
					IPS_SetName($MediaID, $this->Translate('Snapshot'));
					IPS_SetIdent($MediaID, 'Snapshot');
				}
			} else {
				// Migration: fruehere Versionen legten die Snapshot-Datei direkt im
				// IP-Symcon-Hauptverzeichnis ab statt im media-Verzeichnis (Konvention).
				// Die eigene Altdatei einmalig entfernen; der neue Pfad wird beim
				// naechsten Snapshot in getSnapshot() gesetzt.
				$alteDatei = IPS_GetKernelDir() . 'Snapshot_' . $this->InstanceID . '.jpeg';
				if (file_exists($alteDatei)) {
					@unlink($alteDatei);
				}
				if (!$snapshotEnabled) {
					// Kein Kameratyp oder Snapshot deaktiviert: Medienobjekt samt Datei entfernen
					IPS_DeleteMedia($MedienID,true);
				}
			}

			$isEnvSensor = in_array($this->ReadPropertyString('DeviceType'), ['UP-Sense', 'UP-AirQuality']);
			$isAirQuality = $this->ReadPropertyString('DeviceType') == 'UP-AirQuality';
			$this->MaintainVariable( 'Temperature', $this->Translate( 'Temperature' ), 2, [ 'PRESENTATION' => VARIABLE_PRESENTATION_VALUE_PRESENTATION, 'MAX'=>100,'MIN'=>-50,'USAGE_TYPE'=> 1,'DIGITS'=> 2, 'SUFFIX'=> ' °C' , 'ICON'=> 'temperature-list'], $vpos++, ($this->ReadPropertyBoolean("Temperature") && $isEnvSensor) );
			$this->MaintainVariable( 'Humidity', $this->Translate( 'Humidity' ), 2, [ 'PRESENTATION' => VARIABLE_PRESENTATION_VALUE_PRESENTATION, 'MAX'=>100,'MIN'=>0,'USAGE_TYPE'=> 0,'DIGITS'=> 0, 'SUFFIX'=> ' % RH' , 'ICON'=> 'droplet-degree'], $vpos++, ($this->ReadPropertyBoolean("Humidity") && $isEnvSensor) );
			$this->MaintainVariable( 'Illuminance', $this->Translate( 'Illuminance' ), 2, [ 'PRESENTATION' => VARIABLE_PRESENTATION_VALUE_PRESENTATION, 'MAX'=>100000,'MIN'=>0,'USAGE_TYPE'=> 0,'DIGITS'=> 0, 'SUFFIX'=> ' Lux' , 'ICON'=> 'sun'], $vpos++, ($this->ReadPropertyBoolean("Illuminance")&& $this->ReadPropertyString('DeviceType') == 'UP-Sense') );
			// UP-AirQuality: Luftqualitaetswerte
			$this->MaintainVariable( 'AQI', $this->Translate( 'Air Quality Index' ), 1, [ 'PRESENTATION' => VARIABLE_PRESENTATION_VALUE_PRESENTATION, 'MAX'=>500,'MIN'=>0,'USAGE_TYPE'=> 0,'DIGITS'=> 0, 'ICON'=> 'wind'], $vpos++, ($this->ReadPropertyBoolean('AQI') && $isAirQuality) );
			$this->MaintainVariable( 'Vape', $this->Translate( 'Vape Index' ), 2, [ 'PRESENTATION' => VARIABLE_PRESENTATION_VALUE_PRESENTATION, 'MIN'=>0,'USAGE_TYPE'=> 0,'DIGITS'=> 0, 'ICON'=> 'smoke'], $vpos++, ($this->ReadPropertyBoolean('Vape') && $isAirQuality) );
			$this->MaintainVariable( 'TVOC', $this->Translate( 'TVOC' ), 2, [ 'PRESENTATION' => VARIABLE_PRESENTATION_VALUE_PRESENTATION, 'MIN'=>0,'USAGE_TYPE'=> 0,'DIGITS'=> 0, 'SUFFIX'=> ' ppb', 'ICON'=> 'wind'], $vpos++, ($this->ReadPropertyBoolean('TVOC') && $isAirQuality) );
			$this->MaintainVariable( 'VOC', $this->Translate( 'VOC' ), 2, [ 'PRESENTATION' => VARIABLE_PRESENTATION_VALUE_PRESENTATION, 'MIN'=>0,'USAGE_TYPE'=> 0,'DIGITS'=> 0, 'ICON'=> 'wind'], $vpos++, ($this->ReadPropertyBoolean('VOC') && $isAirQuality) );
			$this->MaintainVariable( 'CO2', $this->Translate( 'CO2' ), 2, [ 'PRESENTATION' => VARIABLE_PRESENTATION_VALUE_PRESENTATION, 'MIN'=>0,'USAGE_TYPE'=> 0,'DIGITS'=> 0, 'SUFFIX'=> ' ppm', 'ICON'=> 'smog'], $vpos++, ($this->ReadPropertyBoolean('CO2') && $isAirQuality) );
			$this->MaintainVariable( 'PM1', $this->Translate( 'PM1.0' ), 2, [ 'PRESENTATION' => VARIABLE_PRESENTATION_VALUE_PRESENTATION, 'MIN'=>0,'USAGE_TYPE'=> 0,'DIGITS'=> 1, 'SUFFIX'=> ' µg/m³', 'ICON'=> 'smog'], $vpos++, ($this->ReadPropertyBoolean('PM1') && $isAirQuality) );
			$this->MaintainVariable( 'PM25', $this->Translate( 'PM2.5' ), 2, [ 'PRESENTATION' => VARIABLE_PRESENTATION_VALUE_PRESENTATION, 'MIN'=>0,'USAGE_TYPE'=> 0,'DIGITS'=> 1, 'SUFFIX'=> ' µg/m³', 'ICON'=> 'smog'], $vpos++, ($this->ReadPropertyBoolean('PM25') && $isAirQuality) );
			$this->MaintainVariable( 'PM4', $this->Translate( 'PM4.0' ), 2, [ 'PRESENTATION' => VARIABLE_PRESENTATION_VALUE_PRESENTATION, 'MIN'=>0,'USAGE_TYPE'=> 0,'DIGITS'=> 1, 'SUFFIX'=> ' µg/m³', 'ICON'=> 'smog'], $vpos++, ($this->ReadPropertyBoolean('PM4') && $isAirQuality) );
			$this->MaintainVariable( 'PM10', $this->Translate( 'PM10' ), 2, [ 'PRESENTATION' => VARIABLE_PRESENTATION_VALUE_PRESENTATION, 'MIN'=>0,'USAGE_TYPE'=> 0,'DIGITS'=> 1, 'SUFFIX'=> ' µg/m³', 'ICON'=> 'smog'], $vpos++, ($this->ReadPropertyBoolean('PM10') && $isAirQuality) );
			$this->MaintainVariable( 'NOX', $this->Translate( 'NOX' ), 2, [ 'PRESENTATION' => VARIABLE_PRESENTATION_VALUE_PRESENTATION, 'MIN'=>0,'USAGE_TYPE'=> 0,'DIGITS'=> 0, 'ICON'=> 'smog'], $vpos++, ($this->ReadPropertyBoolean('NOX') && $isAirQuality) );
			
			$active = $this->ReadPropertyBoolean('Active');
			if ($active && $this->ReadPropertyString('DeviceType') == 'Camera') {
				$arrayStream = array();
				$streamQuality = array();
				if ($this->ReadPropertyBoolean('StreamLow')) {
					$streamQuality[] = 'low';
				}
				if ($this->ReadPropertyBoolean('StreamMedium')) {
					$streamQuality[] = 'medium';
				}
				if ($this->ReadPropertyBoolean('StreamHigh')) {
					$streamQuality[] = 'high';
				}
				$arrayStream=array('qualities' => $streamQuality);
				$this->SendDebug("UnifiPDevice", "Stream Qualities: " . json_encode($arrayStream), 0);
				$this->Send('createStream', json_encode($arrayStream));
				
			} elseif ($active && $this->ReadPropertyString('DeviceType') == 'UP-Sense') {
				$arraySettings = array();
				$arraySettings['temperatureSettings'] = ['isEnabled'=> $this->ReadPropertyBoolean('Temperature')];
				$arraySettings['humiditySettings'] = ['isEnabled'=> $this->ReadPropertyBoolean('Humidity')];
				$arraySettings['lightSettings'] = ['isEnabled'=> $this->ReadPropertyBoolean('Illuminance')];
				$arraySettings['motionSettings'] = ['isEnabled'=> $this->ReadPropertyBoolean('Motion')];
				$this->SendDebug("UnifiPDevice", "Settings: " . json_encode($arraySettings), 0);
				$this->Send('patchSettingSensor', json_encode($arraySettings));
			}
			// Laufende Updates kommen per WebSocket; der interne Timer dient nur als
			// Fallback-Vollabgleich fuer verpasste WS-Updates (Downtime etc.)
			$this->SetTimerInterval( 'Collect Data', $active ? self::FALLBACK_SYNC_SEC * 1000 : 0 );
			// Merker fuer den verzoegerten privAPI-Abruf zuruecksetzen (Timer wurden neu aufgesetzt)
			$this->SetBuffer('PrivApiPending', '');
			$this->SetTimerInterval('UpdatePrivApi', 0);

			// Zweiter Timer: Snapshot regelmaessig aktualisieren (nur Kamera + aktiv + Snapshot nicht deaktiviert)
			$SnapshotTimerMS = $this->ReadPropertyInteger( 'SnapshotTimer' ) * 1000;
			if ( $active && $snapshotEnabled && $this->ReadPropertyBoolean('SnapshotTimerActive') ) {
				$this->SetTimerInterval( 'Update Snapshot', $SnapshotTimerMS );
			} else {
				$this->SetTimerInterval( 'Update Snapshot', 0 );
			}
			if ( !$active )
			{
				// instance inactive
				$this->SetStatus( 104 );
			} else {
				// instance active
				$this->SetStatus( 102 );
				// getData() statt nur getDeviceData: fordert bei aktivierter inoffizieller API
				// auch die privAPI-Daten an (Privatsphaere, Aufzeichnungs-Modus), damit
				// Variablen und Kachel direkt nach dem Uebernehmen gefuellt sind
				$this->getData();
			}


			$this->MaintainVariable( 'State', $this->Translate( 'State' ), 3, [ 'PRESENTATION' => VARIABLE_PRESENTATION_VALUE_PRESENTATION,
																				'OPTIONS'=> '[{"Value":"CONNECTED","Caption":"'.$this->Translate( 'Connected' ).'","IconActive":false,"IconValue":"","ColorActive":true,"ColorValue":65280},{"Value":"CONNECTING","Caption":"'.$this->Translate( 'Connecting' ).'","IconActive":false,"IconValue":"","ColorActive":true,"ColorValue":16776960},{"Value":"DISCONNECTED","Caption":"'.$this->Translate( 'Disconnected' ).'","IconActive":false,"IconValue":"","ColorActive":true,"ColorValue":16711680}]'
																				,'ICON'=> 'link'], $vpos++, 1 );


		}


		public function Send(string $api, string $param1)
		{
			if ($this->HasActiveParent()) {
				$data=$this->SendDataToParent(json_encode(['DataID' => '{BBE44630-5AEE-27A0-7D2E-E1D2D776B83B}',
					'Api' => $api,
					'InstanceID' => $this->InstanceID,
					'Param1' => $param1,
					'ID' => $this->ReadPropertyString('ID')
					]));
				if (!$data) {
					$this->SendDebug("UnifiPDevice", "Send Data error: " . $api, 0);
					return;
				};
				switch($api) {
					case "getSnapshot":
						$array=unserialize($data);
						$this->SendDebug("UnifiPDevice", "Snapshot: " .json_encode($array), 0);
						$this->getSnapshot($array);
						$this->SetValue('snapshot', 1);
						$this->MaintainVariable( 'snapshot', $this->Translate( 'Snapshot' ), 1, [ 'PRESENTATION' => VARIABLE_PRESENTATION_ENUMERATION,'LAYOUT'=> 2, 'OPTIONS'=>'[{"Caption":"Snapshot","Color":65280,"IconActive":false,"IconValue":"","Value":1}]', 'ICON'=> 'camera-polaroid'], 0, $this->ReadPropertyString('DeviceType') == 'Camera');
						break;
					case "getDevices":
						$deviceData=unserialize($data);
						$this->SendDebug("UnifiPDevice", "Data: " . json_encode($deviceData), 0);
						$this->UpdateFormField("ID", "options", json_encode($deviceData));
						$this->SetBuffer("devices", json_encode($deviceData));
						break;
					case "createStream":
					case "getStreams":
						$streams=unserialize($data);
						$this->SendDebug("UnifiPDevice", "Data: " . json_encode($streams), 0);
						if ( is_array( $streams ) && isset( $streams ) ) {
							if (isset($streams['high'])) {
								$urlStream = $streams['high'];
								if (isset($urlStream) && !empty($urlStream)) {
									$this->SendDebug("UnifiPDevice", "Stream High URL: " . $urlStream, 0);
									if (!$this->ReadPropertyBoolean('StreamHigh')) {
										$this->UpdateFormField("StreamHigh", "value", true);										
									}
									$MedienID = @$this->GetIDForIdent('Stream_High');
									$this->SendDebug("UnifiPDevice", "Stream High: " . $MedienID, 0);
									if ($MedienID && $MedienID > 0) {
										IPS_SetMediaFile($MedienID, $urlStream, true);										
									} else {
										$MedienID = IPS_CreateMedia(3);
										IPS_SetParent($MedienID, $this->InstanceID);
										IPS_SetName($MedienID, 'Stream_High');
										IPS_SetIdent($MedienID, 'Stream_High');
										IPS_SetMediaFile($MedienID, $urlStream, true);
									}
								} else {
									$MedienID = @$this->GetIDForIdent('Stream_High');
									if ($MedienID > 0) {
										IPS_SetMediaFile($MedienID, $urlStream, true);
										IPS_DeleteMedia ($MedienID,true);
									}							
								}
							}
							if (isset($streams['medium'])) {
								$urlStream = $streams['medium'];
								if (isset($urlStream) && !empty($urlStream)) {
									$this->SendDebug("UnifiPDevice", "Stream Medium URL: " . $urlStream, 0);
									if (!$this->ReadPropertyBoolean('StreamMedium')) {
										$this->UpdateFormField("StreamMedium", "value", true);
									} 
									$MedienID = @$this->GetIDForIdent('Stream_Medium');
									$this->SendDebug("UnifiPDevice", "Stream Medium: " . $MedienID, 0);
									if ($MedienID && $MedienID > 0) {
										IPS_SetMediaFile($MedienID, $urlStream, true);										
									} else {
										$MedienID = IPS_CreateMedia(3);
										IPS_SetParent($MedienID, $this->InstanceID);
										IPS_SetName($MedienID, 'Stream_Medium');
										IPS_SetIdent($MedienID, 'Stream_Medium');
										IPS_SetMediaFile($MedienID, $urlStream, true);
									}
								} else {
									$MedienID = @$this->GetIDForIdent('Stream_Medium');
									if ($MedienID > 0) {
											IPS_SetMediaFile($MedienID, $urlStream, true);
											IPS_DeleteMedia ($MedienID,true);
									}
								}
							} 
							if (isset($streams['low'])) {
								$urlStream = $streams['low'];
								if (isset($urlStream) && !empty($urlStream)) {
									if (!$this->ReadPropertyBoolean('StreamLow')) {
										$this->UpdateFormField("StreamLow", "value", true);
									} 
									$MedienID = @$this->GetIDForIdent('Stream_Low');
									$this->SendDebug("UnifiPDevice", "Stream Low: " . $MedienID, 0);
									if ($MedienID && $MedienID > 0) {
										IPS_SetMediaFile($MedienID, $urlStream, true);										
									}	else {
										$MedienID = IPS_CreateMedia(3);
										IPS_SetParent($MedienID, $this->InstanceID);
										IPS_SetName($MedienID, 'Stream_Low');
										IPS_SetIdent($MedienID, 'Stream_Low');
										IPS_SetMediaFile($MedienID, $urlStream, true);
									}
								} else {
									$MedienID = @$this->GetIDForIdent('Stream_Low');
									if ($MedienID > 0) {
											IPS_SetMediaFile($MedienID, $urlStream, true);
											IPS_DeleteMedia ($MedienID,true);
									}
								}
							}
						}
						break;					
					case "getDeviceData":
						$deviceData = unserialize($data);
						$this->SendDebug("UnifiPDevice", "Device Data: " . json_encode($deviceData), 0);
						if (is_array($deviceData)) {
							$this->processDeviceData($deviceData);
						}
						break;
					case 'privApi_getCamera':
					case 'privApi_getSensor':
						$deviceData = unserialize($data);
						if (is_array($deviceData)) {
							$this->SendDebug("UnifiPDevice", $api . ": Data: " . json_encode($deviceData), 0);
							$this->processPrivApiDeviceData($deviceData);
						}
						break;
					case 'privApi_setRecordingMode':
						$ret = unserialize($data);
						$this->SendDebug("UnifiPDevice", "privApi_setRecordingMode: ret=" . json_encode($ret), 0);
						return $ret;
					case 'privApi_setPrivacy':
						$ret = unserialize($data);
						$this->SendDebug("UnifiPDevice", "privApi_setPrivacy: ret=" . json_encode($ret), 0);
						return $ret;
					case 'ptzGoto':
					case 'privApi_getPtzPresets':
						$ret = @unserialize($data);
						$this->SendDebug("UnifiPDevice", $api . ": ret=" . json_encode($ret), 0);
						return $ret;
					default:
						$this->SendDebug("UnifiPDevice", "Keine Antwortverarbeitung noetig fuer API: " . $api, 0);
						break;
				}
			}
		}

		public function ReceiveData($JSONString): string
		{
			$data = json_decode($JSONString, true);
			if (!is_array($data)) {
				return '';
			}
			$api = $data['Api'] ?? '';
			if ($api === 'fullSync') {
				// Gateway meldet wiederhergestellte WebSocket-Verbindung -> Vollabgleich
				if ($this->ReadPropertyBoolean('Active')) {
					$this->getData();
				}
				return '';
			}
			if ($api !== 'wsUpdate') {
				return '';
			}
			$myID = $this->ReadPropertyString('ID');
			if ($myID === '' || ($data['id'] ?? '') !== $myID) {
				return '';
			}
			if (!$this->ReadPropertyBoolean('Active')) {
				return '';
			}
			$message = json_decode($data['data'] ?? '', true);
			if (!is_array($message) || !isset($message['item']) || !is_array($message['item'])) {
				return '';
			}
			$this->SendDebug("UnifiPDevice", "WS-Update (" . ($message['type'] ?? '?') . "): " . json_encode($message['item']), 0);
			if (($message['type'] ?? '') === 'remove') {
				$this->SetValue('State', 'DISCONNECTED');
				$this->TileUpdate(['state' => 'DISCONNECTED']);
				return '';
			}
			$this->processDeviceData($message['item']);

			// verzoegerter, gesammelter Abruf der privAPI-Daten
			if ($this->privFeaturesEnabled()) {
				$this->schedulePrivApiUpdate();
			}

			return '';
		}

		// Verarbeitet Geraetedaten aus REST-Abfragen und WebSocket-Updates.
		// WS-Updates sind partiell - es duerfen nur vorhandene Felder gesetzt werden.
		private function processDeviceData(array $deviceData): void
		{
			$deviceType = $this->ReadPropertyString('DeviceType');
			if ($deviceType == 'Camera') {
				if (isset($deviceData['isMicEnabled'])) {
					$this->SetValue('micEnabled', (bool)$deviceData['isMicEnabled']);
				}
				if (isset($deviceData['micVolume'])) {
					$this->SetValue('micVolume', $deviceData['micVolume']);
				}
				if (isset($deviceData['featureFlags']['supportFullHdSnapshot'])) {
					$this->WriteAttributeBoolean('supportFullHDSnapshot', (bool)$deviceData['featureFlags']['supportFullHdSnapshot']);
				}
				$lcdMessageText = '';
				if (isset($deviceData['lcdMessage']) && is_array($deviceData['lcdMessage'])) {
					$lcdMessageText = $deviceData['lcdMessage']['text'] ?? '';
				}
				if ($lcdMessageText !== '') {
					$this->MaintainVariable('lcdMessage',$this->Translate('LCD Message'),3,['PRESENTATION' => VARIABLE_PRESENTATION_VALUE_PRESENTATION,'ICON' => 'text'], 201, true);
					$this->MaintainAction('lcdMessage', true);
					$this->SetValue('lcdMessage', (string)$lcdMessageText);
				}
			} elseif ($deviceType == 'Speaker') {
				if (isset($deviceData['volume'])) {
					$this->SetValue('volume', $deviceData['volume']);
				}
				if (isset($deviceData['micVolume'])) {
					$this->SetValue('micVolume', $deviceData['micVolume']);
				}
				if (isset($deviceData['isMicEnabled'])) {
					$this->SetValue('micEnabled', (bool)$deviceData['isMicEnabled']);
				}
				if (isset($deviceData['speakerState']['status'])) {
					$this->SetValue('speakerStatus', $deviceData['speakerState']['status']);
				}
				if (isset($deviceData['speakerState']['mode'])) {
					$this->SetValue('speakerMode', $deviceData['speakerState']['mode']);
				}
			} elseif ($deviceType == 'UP-Sense') {
				// Nur schreiben, wenn die Variable per Property auch aktiviert ist
				if ($this->ReadPropertyBoolean('Temperature') && isset($deviceData['stats']['temperature']['value'])) {
					$this->SetValue('Temperature', $deviceData['stats']['temperature']['value']);
				}
				if ($this->ReadPropertyBoolean('Humidity') && isset($deviceData['stats']['humidity']['value'])) {
					$this->SetValue('Humidity', $deviceData['stats']['humidity']['value']);
				}
				if ($this->ReadPropertyBoolean('Illuminance') && isset($deviceData['stats']['light']['value'])) {
					$this->SetValue('Illuminance', $deviceData['stats']['light']['value']);
				}
				if (!empty($deviceData['batteryStatus']['percentage'])) {
					$this->MaintainVariable('batteryStatus', $this->Translate('Battery Status'), 1, ['PRESENTATION' => VARIABLE_PRESENTATION_VALUE_PRESENTATION, 'MAX' => 100, 'MIN' => 0, 'USAGE_TYPE' => 0, 'DIGITS' => 0, 'SUFFIX' => ' %', 'ICON' => 'battery-bolt'], 200, 1);
					$this->SetValue('batteryStatus', $deviceData['batteryStatus']['percentage']);
				}
			} elseif ($deviceType == 'UP-AirQuality') {
				// Temperatur/Feuchte liefert der Sensor je nach Protect-Version unter stats oder airQuality
				if ($this->ReadPropertyBoolean('Temperature')) {
					if (isset($deviceData['airQuality']['temperature']['value'])) {
						$this->SetValue('Temperature', $deviceData['airQuality']['temperature']['value']);
					} elseif (isset($deviceData['stats']['temperature']['value'])) {
						$this->SetValue('Temperature', $deviceData['stats']['temperature']['value']);
					}
				}
				if ($this->ReadPropertyBoolean('Humidity')) {
					if (isset($deviceData['airQuality']['humidity']['value'])) {
						$this->SetValue('Humidity', $deviceData['airQuality']['humidity']['value']);
					} elseif (isset($deviceData['stats']['humidity']['value'])) {
						$this->SetValue('Humidity', $deviceData['stats']['humidity']['value']);
					}
				}
				// Luftqualitaetswerte: Ident -> Feld im airQuality-Objekt
				$airQualityMap = [
					'AQI'  => 'aqi',
					'Vape' => 'vape',
					'TVOC' => 'tvoc',
					'VOC'  => 'voc',
					'CO2'  => 'co2',
					'PM1'  => 'pm1p0',
					'PM25' => 'pm2p5',
					'PM4'  => 'pm4p0',
					'PM10' => 'pm10p0',
					'NOX'  => 'nox'
				];
				foreach ($airQualityMap as $ident => $field) {
					if ($this->ReadPropertyBoolean($ident) && isset($deviceData['airQuality'][$field]['value'])) {
						$this->SetValue($ident, $deviceData['airQuality'][$field]['value']);
					}
				}
			}
			if (isset($deviceData['name'])) {
				$this->SetValue('Name', $deviceData['name']);
			}
			if (isset($deviceData['modelKey'])) {
				$this->SetValue('Model', $deviceData['modelKey']);
			}
			// Hardware-Typ (z.B. "UVC G3"): liefert die API erst in neueren Protect-Versionen -
			// Variable daher nur anlegen, wenn das Feld vorhanden ist
			if (isset($deviceData['type']) && $deviceData['type'] !== '') {
				$this->MaintainVariable('Type', $this->Translate('Type'), 3, ['PRESENTATION' => VARIABLE_PRESENTATION_VALUE_PRESENTATION, 'ICON' => 'circle-info'], 103, true);
				$this->SetValue('Type', (string)$deviceData['type']);
			}
			if (isset($deviceData['name']) || isset($deviceData['modelKey'])) {
				$this->SetSummary($this->GetValue('Name') . ' - ' . $this->GetValue('Model'));
			}
			if (isset($deviceData['state'])) {
				$this->SetValue('State', $deviceData['state']);
			}
			if (isset($deviceData['id']) && $this->ReadPropertyBoolean("IDAnzeigen")) {
				$this->SetValue('ID', $deviceData['id']);
			}
			// Kachel (HTML-SDK) mit den Anzeige-Feldern aktualisieren
			$this->TileUpdate($this->TileFromDeviceData($deviceData));
		}

		// Fragt beim Gateway nach, ob die inoffizielle API dort konfiguriert ist
		private function privApiAvailable(): bool
		{
			if (!$this->HasActiveParent()) {
				return false;
			}
			$data = @$this->SendDataToParent(json_encode([
				'DataID'     => '{BBE44630-5AEE-27A0-7D2E-E1D2D776B83B}',
				'Api'        => 'privApi_isEnabled',
				'InstanceID' => $this->InstanceID,
				'Param1'     => '',
				'ID'         => $this->ReadPropertyString('ID')
			]));
			if ($data === false || $data === null) {
				return false;
			}
			return (bool)@unserialize($data);
		}

		// Verarbeitet die Daten der inoffiziellen API: Kamera (Privatsphaere, Aufzeichnungs-Modus)
		// und UP-AirQuality (Luftqualitaetswerte, die die Integration API nicht liefert)
		private function processPrivApiDeviceData(array $deviceData): void
		{
			if (!$this->privFeaturesEnabled()) {
				return;
			}
			$deviceType = $this->ReadPropertyString('DeviceType');
			if ($deviceType == 'Camera') {
				$tile = [];
				// Nur die jeweils einzeln aktivierten Funktionen verarbeiten
				if ($this->ReadPropertyBoolean('privRecordingMode') && isset($deviceData['recordingSettings']['mode'])) {
					$this->SetValue('RecordingMode', (string)$deviceData['recordingSettings']['mode']);
					$tile['recordingMode'] = (string)$deviceData['recordingSettings']['mode'];
				}
				if ($this->ReadPropertyBoolean('privPrivacy') && isset($deviceData['privacyEnabled'])) {
					$this->SetValue('Privacy', (bool)$deviceData['privacyEnabled']);
					$tile['privacy'] = (bool)$deviceData['privacyEnabled'];
				}
				if (!empty($tile)) {
					$this->TileUpdate($tile);
				}
			} elseif ($deviceType == 'UP-AirQuality') {
				// Nur das airQuality-Objekt uebernehmen und durch die vorhandene Verarbeitung
				// schicken (gleiches Format wie die offizielle API) - Name/Typ/Status kommen
				// weiterhin von der offiziellen API, damit sich die Quellen nicht ueberschreiben
				if (isset($deviceData['airQuality']) && is_array($deviceData['airQuality'])) {
					$this->processDeviceData(['airQuality' => $deviceData['airQuality']]);
				}
			}
		}

		private function TileKind(): string
		{
			return 'device';
		}

		private function TileRefresh(): void
		{
			$tile = ['type' => $this->ReadPropertyString('DeviceType')];
			if (trim($this->ReadPropertyString('TileName')) !== '') {
				$tile['name'] = $this->TileDisplayName();
			}
			// Der Buffer ist nach einem Neustart leer: Kopfdaten aus den persistierten Variablen
			// vorbelegen, damit die Kachel nicht ohne Status (= grauer Punkt) oder gar mit
			// veralteten Daten startet, falls der Abgleich unten fehlschlaegt (Gateway noch
			// nicht verbunden, Rate-Limit bei vielen Geraeten).
			foreach (['Name' => 'name', 'Model' => 'model', 'Type' => 'typeName', 'State' => 'state'] as $ident => $key) {
				$varID = @$this->GetIDForIdent($ident);
				if ($varID !== false && $varID > 0 && !isset($tile[$key])) {
					$value = (string)GetValue($varID);
					if ($value !== '') {
						$tile[$key] = $value;
					}
				}
			}
			if ($this->ReadPropertyString('DeviceType') == 'Camera') {
				$tile = array_merge($tile, $this->TileCameraMedia());
				// privAPI-Werte aus den persistierten Variablen vorbelegen
				if ($this->ReadPropertyBoolean('privPrivacy')) {
					$tile['privacy'] = (bool)@$this->GetValue('Privacy');
				}
				if ($this->ReadPropertyBoolean('privRecordingMode')) {
					$tile['recordingMode'] = (string)@$this->GetValue('RecordingMode');
				}
				$tile['presets'] = $this->ptzEnabled() ? $this->ptzStoredPresets() : [];
				$tile['presetsMissing'] = $this->ptzEnabled() ? $this->ptzMissingSlots() : [];
			}
			$this->TileUpdate($tile);
			if ($this->ReadPropertyBoolean('Active') && $this->HasActiveParent()) {
				$this->getData();
			}
		}

		// IDs der Medienobjekte (Stream bevorzugt in hoechster Qualitaet) fuer die Kachel-Buttons
		private function TileCameraMedia(): array
		{
			$snapshotDisabled = $this->ReadPropertyBoolean('SnapshotDisabled');
			$snapshotID = $snapshotDisabled ? false : @$this->GetIDForIdent('Snapshot');
			$streamID = 0;
			foreach (['Stream_High', 'Stream_Medium', 'Stream_Low'] as $ident) {
				$id = @$this->GetIDForIdent($ident);
				if ($id !== false && $id > 0) {
					$streamID = $id;
					break;
				}
			}
			return [
				'snapshotId'  => ($snapshotID !== false && $snapshotID > 0) ? $snapshotID : 0,
				'streamId'    => $streamID,
				'canSnapshot' => !$snapshotDisabled
			];
		}

		// Extrahiert aus (auch partiellen) Geraetedaten nur die Felder, die die Kachel anzeigt.
		private function TileFromDeviceData(array $d): array
		{
			$type = $this->ReadPropertyString('DeviceType');
			$tile = ['type' => $type];
			// Optionaler Anzeigename nur fuer die Kachel; sonst der Name vom Controller
			if (trim($this->ReadPropertyString('TileName')) !== '') {
				$tile['name'] = $this->TileDisplayName();
			} elseif (isset($d['name'])) {
				$tile['name'] = (string)$d['name'];
			}
			if (isset($d['modelKey'])) {
				$tile['model'] = (string)$d['modelKey'];
			}
			// Hardware-Typ (z.B. "UVC G3"), nur in neueren Protect-Versionen vorhanden
			if (isset($d['type']) && $d['type'] !== '') {
				$tile['typeName'] = (string)$d['type'];
			}
			if (isset($d['state'])) {
				$tile['state'] = (string)$d['state'];
			}
			if ($type == 'Camera' || $type == 'Speaker') {
				if (isset($d['isMicEnabled'])) {
					$tile['micEnabled'] = (bool)$d['isMicEnabled'];
				}
				if (isset($d['micVolume'])) {
					$tile['micVolume'] = $d['micVolume'];
				}
			}
			if ($type == 'Camera' && isset($d['lcdMessage']['text'])) {
				$tile['lcdMessage'] = (string)$d['lcdMessage']['text'];
			}
			if ($type == 'Camera') {
				$tile = array_merge($tile, $this->TileCameraMedia());
			}
			if ($type == 'Speaker') {
				if (isset($d['volume'])) {
					$tile['volume'] = $d['volume'];
				}
				if (isset($d['speakerState']['status'])) {
					$tile['speakerStatus'] = (string)$d['speakerState']['status'];
				}
				if (isset($d['speakerState']['mode'])) {
					$tile['speakerMode'] = (string)$d['speakerState']['mode'];
				}
			}
			if ($type == 'UP-Sense') {
				if ($this->ReadPropertyBoolean('Temperature') && isset($d['stats']['temperature']['value'])) {
					$tile['temperature'] = $d['stats']['temperature']['value'];
				}
				if ($this->ReadPropertyBoolean('Humidity') && isset($d['stats']['humidity']['value'])) {
					$tile['humidity'] = $d['stats']['humidity']['value'];
				}
				if ($this->ReadPropertyBoolean('Illuminance') && isset($d['stats']['light']['value'])) {
					$tile['illuminance'] = $d['stats']['light']['value'];
				}
				if (!empty($d['batteryStatus']['percentage'])) {
					$tile['battery'] = $d['batteryStatus']['percentage'];
				}
			}
			if ($type == 'UP-AirQuality') {
				if ($this->ReadPropertyBoolean('Temperature')) {
					$value = $d['airQuality']['temperature']['value'] ?? $d['stats']['temperature']['value'] ?? null;
					if ($value !== null) {
						$tile['temperature'] = $value;
					}
				}
				if ($this->ReadPropertyBoolean('Humidity')) {
					$value = $d['airQuality']['humidity']['value'] ?? $d['stats']['humidity']['value'] ?? null;
					if ($value !== null) {
						$tile['humidity'] = $value;
					}
				}
				// Property => [API-Feld, Kachel-Feld]
				$airQualityMap = [
					'AQI'  => ['aqi', 'aqi'],
					'Vape' => ['vape', 'vape'],
					'TVOC' => ['tvoc', 'tvoc'],
					'VOC'  => ['voc', 'voc'],
					'CO2'  => ['co2', 'co2'],
					'PM1'  => ['pm1p0', 'pm1'],
					'PM25' => ['pm2p5', 'pm25'],
					'PM4'  => ['pm4p0', 'pm4'],
					'PM10' => ['pm10p0', 'pm10'],
					'NOX'  => ['nox', 'nox']
				];
				foreach ($airQualityMap as $property => [$field, $tileKey]) {
					if ($this->ReadPropertyBoolean($property) && isset($d['airQuality'][$field]['value'])) {
						$tile[$tileKey] = $d['airQuality'][$field]['value'];
					}
				}
			}
			return $tile;
		}

		private function getSnapshot(array $array):bool {
			if (!IPS_SemaphoreEnter("UnifiProtectAPI", 500)) {
				$this->SendDebug("UnifiPDevice", "Semaphore Timeout - Request abgebrochen", 0);
				return false;
			}

			try {
				$url= $array['url'];
				$highQuality= $this->ReadAttributeBoolean('supportFullHDSnapshot');
				if ($highQuality) {
					$url .= '?highQuality=true';
				}
				$this->SendDebug("UnifiPDevice", "Get Snapshot URL: " . $url . " - High Quality: " . ($highQuality ? 'Yes' : 'No'), 0);
				$starttime=microtime(true);
				$ch = curl_init();
				curl_setopt( $ch, CURLOPT_URL, $url );
				curl_setopt( $ch, CURLOPT_HTTPGET, true );
				curl_setopt( $ch, CURLOPT_RETURNTRANSFER, true );
				curl_setopt( $ch, CURLOPT_SSL_VERIFYPEER, false );
				curl_setopt( $ch, CURLOPT_SSL_VERIFYHOST, false );
				curl_setopt( $ch, CURLOPT_HTTPHEADER, array( 'X-API-KEY:'.$array['apikey'] ) );
				curl_setopt( $ch, CURLOPT_SSLVERSION, 'CURL_SSLVERSION_TLSv1' );
				// Timeout-Einstellungen
				curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 5);
				curl_setopt($ch, CURLOPT_TIMEOUT, 10);  
				$RawData = curl_exec($ch);
				$curl_error = curl_error($ch);		
				if ($RawData === false) {
					// Handle error
					$this->SendDebug("UnifiPDevice", "Curl error: " . $curl_error, 0);
					//$this->SetStatus( 201 ); // Set status to error
					return false;
				}
				// Fehler-JSON abfangen
				$json = json_decode($RawData, true);
				if (is_array($json) && isset($json['error'])) {
					$this->SendDebug("UnifiPDevice", "Snapshot error: " . $json['error'] . " - Hinweis: Fremdkameras (z.B. ONVIF) liefern oft keinen Snapshot; in dem Fall die Option 'Snapshot deaktivieren' in der Instanz-Konfiguration setzen.", 0);
					$this->LogMessage("Error getting snapshot: " . $json['error'], KL_ERROR);
					//$this->SetStatus(201);
					return false;
				}
				$this->SendDebug("UnifiPDevice", "Got Snapshot: " . $RawData, 0);
				$MedienID = $this->GetIDForIdent('Snapshot');
				$this->SendDebug("UnifiPDevice", "Snapshot media file: " . $MedienID, 0);
				if ($MedienID && $MedienID > 0) {
					if (isset($RawData) && !empty($RawData)) {
						// Konvention: Mediendateien gehoeren in das media-Verzeichnis von IP-Symcon
					IPS_SetMediaFile($MedienID, 'media' . DIRECTORY_SEPARATOR . 'Snapshot_'.$this->InstanceID.'.jpeg', FALSE);
						IPS_SetMediaContent($MedienID, base64_encode($RawData));
					} else {
						return false;
					}
				} else {
					return false;
				}
				if(microtime(true)-$starttime<=0.05){
					usleep((int)(50-(microtime(true)-$starttime*1000000)));
				}
				return true;
			} finally {
				// Semaphore freigeben
				IPS_SemaphoreLeave("UnifiProtectAPI");
			}
		}

		public function getData():string {
			$this->Send("getDeviceData",$this->ReadPropertyString('DeviceType'));
			$this->fetchPrivApiData();
			$this->ptzRefreshPresets();
			return "";
		}

		/**
		 * Faehrt die Kamera auf ein Preset (-1 = Home). Die Variable Preset haelt danach den
		 * zuletzt erfolgreich gesendeten Slot - nicht die aktuelle Position, die die API
		 * nicht meldet.
		 */
		public function GotoPreset(int $slot): bool
		{
			return $this->ptzGoto($slot) === '';
		}

		/**
		 * Fuehrt den Preset-Befehl aus und liefert '' bei Erfolg, sonst eine lesbare Fehlermeldung.
		 * Ein auf der Kamera nicht belegter Slot wird in der Kachel markiert; bei aktivierter
		 * inoffizieller API wird die Preset-Liste sofort neu gelesen.
		 */
		private function ptzGoto(int $slot): string
		{
			if (!$this->ptzEnabled() || !$this->ReadPropertyBoolean('Active')) {
				$this->SendDebug("UnifiPDevice", "GotoPreset: PTZ-Presets nicht aktiv", 0);
				return $this->Translate('PTZ presets are not enabled for this instance.');
			}
			$name = null;
			foreach ($this->ptzStoredPresets() as $preset) {
				if ($preset['slot'] === $slot) {
					$name = (string)$preset['name'];
					break;
				}
			}
			if ($name === null) {
				$this->SendDebug("UnifiPDevice", "GotoPreset: Slot " . $slot . " ist nicht in der Preset-Liste", 0);
				return sprintf($this->Translate('Slot %d is not in the preset list.'), $slot);
			}
			$ret = $this->Send('ptzGoto', (string)$slot);
			if (is_array($ret) && ($ret['ok'] ?? false) === true) {
				$this->SetValue('Preset', (string)$slot);
				$this->ptzMarkMissing($slot, false);
				return '';
			}
			$reason = is_array($ret) ? (string)($ret['reason'] ?? 'failed') : 'no_response';
			if ($reason === 'preset_not_found') {
				$message = sprintf($this->Translate('Preset "%s" (slot %d) does not exist on the camera. Save the preset in UniFi Protect or remove it from the preset list.'), $name, $slot);
				$this->LogMessage($message, KL_WARNING);
				$this->ptzMarkMissing($slot, true);
				if ($this->privApiAvailable()) {
					$this->ptzRefreshPresets();
				}
				return $message;
			}
			$detail = $reason === 'no_response' ? $this->Translate('no response from the gateway or controller') : ('HTTP ' . (int)($ret['code'] ?? 0) . (($ret['error'] ?? '') !== '' ? ', ' . $ret['error'] : ''));
			$message = sprintf($this->Translate('Moving to preset "%s" (slot %d) failed: %s'), $name, $slot, $detail);
			$this->LogMessage($message, KL_WARNING);
			return $message;
		}

		// Merkt Slots, die laut Kamera nicht belegt sind; die Kachel zeigt sie als Warnung
		private function ptzMarkMissing(int $slot, bool $missing): void
		{
			$slots = array_values(array_filter($this->ptzMissingSlots(), fn ($s) => $s !== $slot));
			if ($missing) {
				$slots[] = $slot;
			}
			$this->WriteAttributeString('ptzMissingSlots', json_encode($slots));
			$this->TileUpdate(['presetsMissing' => $slots]);
		}

		private function ptzMissingSlots(): array
		{
			$slots = json_decode($this->ReadAttributeString('ptzMissingSlots'), true);
			return is_array($slots) ? array_map('intval', $slots) : [];
		}

		private function ptzEnabled(): bool
		{
			return $this->ReadPropertyString('DeviceType') == 'Camera' && $this->ReadPropertyBoolean('ptzPresets');
		}

		// Zuletzt uebernommene Preset-Liste [{slot, name}] (ueberdauert Neustart und API-Fehler)
		private function ptzStoredPresets(): array
		{
			$presets = json_decode($this->ReadAttributeString('ptzPresetOptions'), true);
			return is_array($presets) ? $presets : [];
		}

		/**
		 * Bereinigt eine Preset-Liste: leere Slots entfallen, Slot -1 ohne Namen heisst "Home",
		 * doppelte Slots behalten den ersten Eintrag; sortiert nach Slot (Home zuerst).
		 */
		private function ptzNormalizePresets(array $rows): array
		{
			$presets = [];
			foreach ($rows as $row) {
				if (!is_array($row) || !isset($row['slot']) || !is_numeric($row['slot'])) {
					continue;
				}
				$slot = (int)$row['slot'];
				$name = trim((string)($row['name'] ?? ''));
				if ($slot < -1) {
					continue;
				}
				if ($name === '') {
					if ($slot !== -1) {
						continue;
					}
					$name = $this->Translate('Home');
				}
				if (isset($presets[$slot])) {
					$this->SendDebug("UnifiPDevice", "PTZ-Presets: Slot " . $slot . " doppelt, Eintrag '" . $name . "' ignoriert", 0);
					continue;
				}
				$presets[$slot] = ['slot' => $slot, 'name' => $name];
			}
			ksort($presets);
			return array_values($presets);
		}

		private function ptzPresentation(array $presets): array
		{
			$options = [];
			foreach ($presets as $preset) {
				$options[] = ['Value' => (string)$preset['slot'], 'Caption' => (string)$preset['name'], 'IconValue' => '', 'IconActive' => false, 'Color' => -1];
			}
			return [
				'PRESENTATION' => VARIABLE_PRESENTATION_ENUMERATION,
				'ICON'         => 'camera-cctv',
				'OPTIONS'      => json_encode($options)
			];
		}

		private function ptzApplyPresets(array $presets): void
		{
			$this->WriteAttributeString('ptzPresetOptions', json_encode($presets));
			$this->MaintainVariable('Preset', $this->Translate('Preset'), VARIABLETYPE_STRING, $this->ptzPresentation($presets), self::PRESET_POSITION, true);
			$this->MaintainAction('Preset', true);
			// Markierung fehlender Slots nur behalten, solange der Slot noch in der Liste steht
			$slots = array_column($presets, 'slot');
			$missing = array_values(array_filter($this->ptzMissingSlots(), fn ($s) => in_array($s, $slots, true)));
			$this->WriteAttributeString('ptzMissingSlots', json_encode($missing));
			$this->TileUpdate(['presets' => $presets, 'presetsMissing' => $missing]);
		}

		/**
		 * Liest die Preset-Namen neu: bei aktivierter inoffizieller API vom Controller, sonst
		 * aus der manuellen Liste. Schlaegt der Abruf fehl, bleibt die bisherige Liste stehen.
		 */
		private function ptzRefreshPresets(): void
		{
			if (!$this->ptzEnabled()) {
				return;
			}
			if ($this->privApiAvailable()) {
				$ret = $this->Send('privApi_getPtzPresets', '');
				if (!is_array($ret)) {
					$this->SendDebug("UnifiPDevice", "PTZ-Presets: Abruf ueber die inoffizielle API fehlgeschlagen, bisherige Liste bleibt", 0);
					return;
				}
				$rows = $ret;
				// Home (Slot -1) gibt es laut Integration API immer, die inoffizielle Liste
				// fuehrt es aber nicht; ohne Namen wird es in ptzNormalizePresets zu "Home"
				if (!in_array(-1, array_map('intval', array_column($rows, 'slot')), true)) {
					$rows[] = ['slot' => -1, 'name' => ''];
				}
			} else {
				$rows = json_decode($this->ReadPropertyString('ptzPresetList'), true);
				if (!is_array($rows)) {
					$rows = [];
				}
			}
			$this->ptzApplyPresets($this->ptzNormalizePresets($rows));
		}

		// Sind fuer dieses Geraet Funktionen der inoffiziellen API aktiviert?
		private function privFeaturesEnabled(): bool
		{
			$deviceType = $this->ReadPropertyString('DeviceType');
			if ($deviceType == 'Camera') {
				return $this->ReadPropertyBoolean('privPrivacy') || $this->ReadPropertyBoolean('privRecordingMode');
			}
			if ($deviceType == 'UP-AirQuality') {
				// Die Luftqualitaetswerte kommen ausschliesslich ueber die inoffizielle API
				foreach (['AQI', 'Vape', 'TVOC', 'VOC', 'CO2', 'PM1', 'PM25', 'PM4', 'PM10', 'NOX'] as $property) {
					if ($this->ReadPropertyBoolean($property)) {
						return true;
					}
				}
			}
			return false;
		}

		// Fordert die Daten der inoffiziellen API an - je Geraetetyp der passende Endpunkt
		private function fetchPrivApiData(): void
		{
			if (!$this->privFeaturesEnabled()) {
				return;
			}
			$deviceType = $this->ReadPropertyString('DeviceType');
			if ($deviceType == 'Camera') {
				$this->Send('privApi_getCamera', $deviceType);
			} elseif ($deviceType == 'UP-AirQuality') {
				$this->Send('privApi_getSensor', $deviceType);
			}
		}

		public function updateSnapshot():void {
			if ($this->ReadPropertyString('DeviceType') != 'Camera' || $this->ReadPropertyBoolean('SnapshotDisabled')) {
				return;
			}
			$this->SendDebug("UnifiPDevice", "Timer: Update Snapshot", 0);
			$this->Send('getSnapshot','');
		}

		public function GetConfigurationForm():string{			
			if ($this->HasActiveParent()) {
				$this->Send("getDevices",$this->ReadPropertyString('DeviceType'));
			}	
			$arrayStatus = array();
			$arrayStatus[] = array( 'code' => 102, 'icon' => 'active', 'caption' => $this->Translate('Instanz ist aktiv') );
			$arrayStatus[] = array( 'code' => 104, 'icon' => 'inactive', 'caption' => $this->Translate('Instanz ist inaktiv') );

			$arrayElements = array();
			$arrayElements[] = array( 'type' => 'Label','bold' => true, 'label' => $this->Translate('UniFi Protect Device'));
			$arrayElements[] = array( 'type' => 'CheckBox', 'name' => 'Active', 'caption' => $this->Translate('Active (updates via WebSocket)'));
			$arrayOptions[] = array( 'caption' => 'Camera', 'value' => 'Camera' );
			$arrayOptions[] = array( 'caption' => 'All-In-One Sensor', 'value' => 'UP-Sense' );
			$arrayOptions[] = array( 'caption' => 'Vape/Air Quality Sensor', 'value' => 'UP-AirQuality' );
			$arrayOptions[] = array( 'caption' => 'Chime', 'value' => 'Chime' );
			$arrayOptions[] = array( 'caption' => 'Light', 'value' => 'Light' );
			$arrayOptions[] = array( 'caption' => 'Speaker', 'value' => 'Speaker' );
			$arrayElements[] = array( 'type' => 'Select', 'name' => 'DeviceType', 'caption' => $this->Translate('Device Type'), 'options' => $arrayOptions );

			unset($arrayOptions);
			$Bufferdata = $this->GetBuffer("devices");
			if ($Bufferdata=="") {
				$arrayOptions[] = array( 'caption' => 'Test', 'value' => '' );
			} else {
				$arrayOptions=json_decode($Bufferdata);
			}		
			$arrayElements[] = array( 'type' => 'Select', 'name' => 'ID', 'caption' => $this->Translate('Device ID'), 'options' => $arrayOptions );
			$arrayElements[] = array( 'type' => 'ValidationTextBox', 'name' => 'TileName', 'caption' => $this->Translate('Tile display name (optional)') );
			unset($arrayOptions);
			$arrayOptions[] = array( 'type' => 'CheckBox', 'name' => 'IDAnzeigen', 'width' => '220px','caption' => $this->Translate('Show ID') );			
			$arrayElements[] = array( 'type' => 'RowLayout',  'items' => $arrayOptions );
			unset($arrayOptions);
			if ($this->ReadPropertyString('DeviceType') == 'Camera') {
				$arrayOptions[] = array( 'type' => 'CheckBox', 'name' => 'StreamLow','width' => '180px', 'caption' => $this->Translate('Stream Low') );
				$arrayOptions[] = array( 'type' => 'CheckBox', 'name' => 'StreamMedium','width' => '180px', 'caption' => $this->Translate('Stream Medium') );
				$arrayOptions[] = array( 'type' => 'CheckBox', 'name' => 'StreamHigh','width' => '180px', 'caption' => $this->Translate('Stream High') );
				$arrayElements[] = array( 'type' => 'RowLayout',  'items' => $arrayOptions );
				unset($arrayOptions);
				$arrayOptions[] = array( 'type' => 'CheckBox', 'name' => 'SnapshotTimerActive', 'width' => '180px', 'caption' => $this->Translate('Snapshot Timer active') );
				$arrayOptions[] = array( 'type' => 'NumberSpinner', 'name' => 'SnapshotTimer', 'width' => '180px', 'caption' => $this->Translate('Snapshot Timer (s)') );
				$arrayElements[] = array( 'type' => 'RowLayout',  'items' => $arrayOptions );
				unset($arrayOptions);
				$arrayElements[] = array( 'type' => 'CheckBox', 'name' => 'SnapshotDisabled', 'caption' => $this->Translate('Disable snapshot (camera does not support snapshots)') );
				$privApiAvailable = $this->privApiAvailable();
				// PTZ-Presets: Anfahren laeuft ueber die offizielle API und ist daher immer
				// bedienbar; nur die Namen haengen an der inoffiziellen API
				$ptzItems = array();
				$ptzItems[] = array( 'type' => 'Label', 'label' => $this->Translate('Moves a PTZ camera to a saved preset. The variable holds the last preset sent, not the current position.') );
				$ptzItems[] = array( 'type' => 'CheckBox', 'name' => 'ptzPresets', 'caption' => $this->Translate('PTZ-Presets') );
				if ($privApiAvailable) {
					$ptzItems[] = array( 'type' => 'Label', 'label' => $this->Translate('Preset names are read from the controller via the unofficial API. Home is always offered, empty slots are not shown.') );
				} else {
					$ptzItems[] = array( 'type' => 'Label', 'label' => $this->Translate('The unofficial API is not enabled in the gateway: enter the preset slots and names manually (slot -1 = Home, 0 and up = further presets).') );
					$ptzItems[] = array(
						'type'     => 'List',
						'name'     => 'ptzPresetList',
						'caption'  => $this->Translate('Presets'),
						'rowCount' => 5,
						'add'      => true,
						'delete'   => true,
						'sort'     => array( 'column' => 'slot', 'direction' => 'ascending' ),
						'columns'  => array(
							array( 'caption' => $this->Translate('Slot'), 'name' => 'slot', 'width' => '120px', 'add' => 0, 'edit' => array( 'type' => 'NumberSpinner', 'minimum' => -1 ) ),
							array( 'caption' => $this->Translate('Name'), 'name' => 'name', 'width' => 'auto', 'add' => '', 'edit' => array( 'type' => 'ValidationTextBox' ) )
						)
					);
				}
				$arrayElements[] = array( 'type' => 'ExpansionPanel', 'caption' => $this->Translate('PTZ-Presets'), 'expanded' => $this->ReadPropertyBoolean('ptzPresets'), 'items' => $ptzItems );
				// Funktionen der inoffiziellen API: eigener Block, einzeln aktivierbar.
				// Nur bedienbar, wenn die API im Gateway aktiviert und konfiguriert ist;
				// bereits gesetzte Optionen bleiben abschaltbar.
				$privItems = array();
				$privItems[] = array( 'type' => 'Label', 'label' => $this->Translate('These functions use the unofficial Protect API and require it to be enabled in the gateway (local user + password).') );
				if (!$privApiAvailable) {
					$privItems[] = array( 'type' => 'Label', 'label' => $this->Translate('Unofficial API is not enabled or not configured in the gateway.') );
				}
				$privItems[] = array( 'type' => 'CheckBox', 'name' => 'privPrivacy', 'caption' => $this->Translate('Privacy switch'), 'enabled' => $privApiAvailable || $this->ReadPropertyBoolean('privPrivacy') );
				$privItems[] = array( 'type' => 'CheckBox', 'name' => 'privRecordingMode', 'caption' => $this->Translate('Recording mode'), 'enabled' => $privApiAvailable || $this->ReadPropertyBoolean('privRecordingMode') );
				$arrayElements[] = array( 'type' => 'ExpansionPanel', 'caption' => $this->Translate('Unofficial API'), 'expanded' => $this->ReadPropertyBoolean('privPrivacy') || $this->ReadPropertyBoolean('privRecordingMode'), 'items' => $privItems );
			}
			if ($this->ReadPropertyString('DeviceType') == 'UP-Sense') {
				$arrayOptions[] = array( 'type' => 'CheckBox', 'name' => 'Temperature','width' => '180px', 'caption' => $this->Translate('Temperature') );
				$arrayOptions[] = array( 'type' => 'CheckBox', 'name' => 'Humidity','width' => '180px', 'caption' => $this->Translate('Humidity') );
				$arrayOptions[] = array( 'type' => 'CheckBox', 'name' => 'Illuminance','width' => '180px', 'caption' => $this->Translate('Illuminance') );
				$arrayElements[] = array( 'type' => 'RowLayout',  'items' => $arrayOptions );
				$arrayElements[] = array( 'type' => 'CheckBox', 'name' => 'Motion','width' => 'auto', 'caption' => $this->Translate('Motion (Motion shows up in Protect Events)') );
			}
			if ($this->ReadPropertyString('DeviceType') == 'UP-AirQuality') {
				unset($arrayOptions);
				$arrayOptions[] = array( 'type' => 'CheckBox', 'name' => 'Temperature','width' => '180px', 'caption' => $this->Translate('Temperature') );
				$arrayOptions[] = array( 'type' => 'CheckBox', 'name' => 'Humidity','width' => '180px', 'caption' => $this->Translate('Humidity') );
				$arrayElements[] = array( 'type' => 'RowLayout',  'items' => $arrayOptions );
				unset($arrayOptions);
				// Die Luftqualitaetswerte kommen ausschliesslich ueber die inoffizielle API:
				// eigener Block, Werte einzeln aktivierbar, nur bedienbar wenn die API im
				// Gateway aktiviert ist; bereits gesetzte Optionen bleiben abschaltbar.
				$privApiAvailable = $this->privApiAvailable();
				$valueEnabled = function (string $property) use ($privApiAvailable): bool {
					return $privApiAvailable || $this->ReadPropertyBoolean($property);
				};
				$privItems = array();
				$privItems[] = array( 'type' => 'Label', 'label' => $this->Translate('These values are only provided by the unofficial Protect API and require it to be enabled in the gateway (local user + password).') );
				if (!$privApiAvailable) {
					$privItems[] = array( 'type' => 'Label', 'label' => $this->Translate('Unofficial API is not enabled or not configured in the gateway.') );
				}
				$privItems[] = array( 'type' => 'RowLayout', 'items' => array(
					array( 'type' => 'CheckBox', 'name' => 'AQI','width' => '180px', 'caption' => $this->Translate('Air Quality Index'), 'enabled' => $valueEnabled('AQI') ),
					array( 'type' => 'CheckBox', 'name' => 'Vape','width' => '180px', 'caption' => $this->Translate('Vape Index'), 'enabled' => $valueEnabled('Vape') ),
					array( 'type' => 'CheckBox', 'name' => 'CO2','width' => '180px', 'caption' => 'CO2', 'enabled' => $valueEnabled('CO2') )
				) );
				$privItems[] = array( 'type' => 'RowLayout', 'items' => array(
					array( 'type' => 'CheckBox', 'name' => 'TVOC','width' => '180px', 'caption' => 'TVOC', 'enabled' => $valueEnabled('TVOC') ),
					array( 'type' => 'CheckBox', 'name' => 'VOC','width' => '180px', 'caption' => 'VOC', 'enabled' => $valueEnabled('VOC') ),
					array( 'type' => 'CheckBox', 'name' => 'NOX','width' => '180px', 'caption' => 'NOX', 'enabled' => $valueEnabled('NOX') )
				) );
				$privItems[] = array( 'type' => 'RowLayout', 'items' => array(
					array( 'type' => 'CheckBox', 'name' => 'PM1','width' => '180px', 'caption' => 'PM1.0', 'enabled' => $valueEnabled('PM1') ),
					array( 'type' => 'CheckBox', 'name' => 'PM25','width' => '180px', 'caption' => 'PM2.5', 'enabled' => $valueEnabled('PM25') ),
					array( 'type' => 'CheckBox', 'name' => 'PM4','width' => '180px', 'caption' => 'PM4.0', 'enabled' => $valueEnabled('PM4') ),
					array( 'type' => 'CheckBox', 'name' => 'PM10','width' => '180px', 'caption' => 'PM10', 'enabled' => $valueEnabled('PM10') )
				) );
				$arrayElements[] = array( 'type' => 'ExpansionPanel', 'caption' => $this->Translate('Unofficial API'), 'expanded' => $this->privFeaturesEnabled(), 'items' => $privItems );
			}

			$arrayActions = array();
			unset($arrayOptions);
			$arrayOptions[] = array( 'type' => 'Button', 'label' => $this->Translate('Get Devices'), 'width' => '220px','onClick' => 'UNIFIPDV_Send($id,"getDevices","'.$this->ReadPropertyString('DeviceType').'");' );
			if ($this->ReadPropertyString('DeviceType') == 'Camera') {
				$arrayOptions[] = array( 'type' => 'Button', 'label' => $this->Translate('Get Streams'),'width' => '220px', 'onClick' => 'UNIFIPDV_Send($id,"getStreams","");' );
				$arrayOptions[] = array( 'type' => 'Button', 'label' => $this->Translate('Get Snapshot'), 'width' => '220px','onClick' => 'UNIFIPDV_Send($id,"getSnapshot","");' );
			}
			$arrayOptions[] = array( 'type' => 'Button', 'label' => $this->Translate('Get Device Data'), 'width' => '220px','onClick' => 'UNIFIPDV_getData($id);' );			
			$arrayActions[] = array( 'type' => 'RowLayout',  'items' => $arrayOptions	 );
			return JSON_encode( array( 'status' => $arrayStatus, 'elements' => $arrayElements, 'actions' => $arrayActions ) );
	    }
		
		public function RequestAction($Ident, $Value): void {
			switch($Ident) {
				case "micVolume":
					//Hier würde normalerweise eine Aktion z.B. das Schalten ausgeführt werden
					//Ausgaben über 'echo' werden an die Visualisierung zurückgeleitet

					$this->SendDebug("UnifiPDevice", "micVolume: New state is $Value", 0);
					if ($this->ReadPropertyString('DeviceType') == 'Speaker') {
						$this->Send('patchSettingSpeaker', json_encode(array('micVolume' => (int)$Value)));
					} else {
						$this->Send('patchSettingCamera', json_encode(array('micVolume' => (int)$Value)));
					}

					//Neuen Wert in die Statusvariable schreiben
					$this->SetValue($Ident, $Value);
					break;
				case "volume":
					$this->SendDebug("UnifiPDevice", "volume: New state is $Value", 0);
					$this->Send('patchSettingSpeaker', json_encode(array('volume' => (int)$Value)));
					$this->SetValue($Ident, $Value);
					break;
				case "micEnabled":
					$this->SendDebug("UnifiPDevice", "micEnabled: New state is $Value", 0);
					$this->Send('patchSettingSpeaker', json_encode(array('isMicEnabled' => (bool)$Value)));
					$this->SetValue($Ident, (bool)$Value);
					break;
				case 'snapshot':
					$idIdent=$this->GetIDForIdent($Ident);
					if ($Value == 1) {
						$this->MaintainVariable( 'snapshot', $this->Translate( 'Snapshot' ), 1, [ 'PRESENTATION' => VARIABLE_PRESENTATION_ENUMERATION,'LAYOUT'=> 2, 'OPTIONS'=>'[{"Caption":"Erzeuge Snapshot...","Color":16711680,"IconActive":false,"IconValue":"","Value":0}]', 'ICON'=> 'camera-polaroid'], 0, $this->ReadPropertyString('DeviceType') == 'Camera');
						$this->SetValue($Ident, 0);
						$this->Send('getSnapshot','');
						$this->SendDebug("UnifiPDevice", "Get Snapshot...", 0);						
					} else {
						$varTmp=IPS_GetVariable($idIdent);
						if ((time()-$varTmp['VariableChanged']) > 10) {
							$this->SetValue($Ident, 1);
							$this->SendDebug("UnifiPDevice", "Error waiting on snapshot-", 0);
							return;
						}
						$this->SetValue($Ident, 0);
						$this->SendDebug("UnifiPDevice", "Already waiting on Snapshot: ".$this->GetValue($Ident), 0);
					}
					break;
				case 'lcdMessage':
                    $this->SendDebug('UnifiPDevice', 'lcdMessage: New value is '.$Value, 0);
                    $payload = [
                        'lcdMessage' => [
                            'type' => 'CUSTOM_MESSAGE',
                            'text' => (string)$Value
                        ]
                    ];
                    $this->Send('patchSettingCamera', json_encode($payload));
                    $this->SetValue($Ident, (string)$Value);
                    break;
				case 'RecordingMode':
					$this->SendDebug("UnifiPDevice", "RecordingMode: New state is " . $Value, 0);
					$payload = [
						'recordingMode' => (string) $Value,
					];
					$ret = $this->Send('privApi_setRecordingMode', json_encode($payload));
					$this->SendDebug("UnifiPDevice", "RecordingMode: ret=" . json_encode($ret), 0);
					// Send() liefert null, wenn kein aktiver Parent vorhanden ist
					if (is_array($ret) && ($ret['status'] ?? false)) {
						$this->SetValue($Ident, (string) $Value);
						$this->TileUpdate(['recordingMode' => (string) $Value]);
						$this->schedulePrivApiUpdate();
					}
					break;
				case 'Privacy':
					$this->SendDebug("UnifiPDevice", "Privacy: New state is " . json_encode($Value), 0);
					$b = (bool) $Value;
					if ($b) {
						$payload = [
							'enabled'       => true,
							'micVolume'     => 0,
							'recordingMode' => 'never',
						];
					} else {
						$prev = @json_decode($this->ReadAttributeString('prevValues4Privacy'), true);
						$payload = [
							'enabled'       => false,
							'micVolume'     => $prev['micVolume'] ?? 70,
							'recordingMode' => $prev['recordingMode'] ?? 'detections',
						];
					}
					$ret = $this->Send('privApi_setPrivacy', json_encode($payload));
					$this->SendDebug("UnifiPDevice", "Privacy: ret=" . json_encode($ret), 0);
					// Send() liefert null, wenn kein aktiver Parent vorhanden ist
					if (is_array($ret) && ($ret['status'] ?? false)) {
						$this->WriteAttributeString('prevValues4Privacy', $b ? json_encode($ret['prev'] ?? []) : '');
						$this->SetValue($Ident, $b);
						$this->SetValue('micVolume', $payload['micVolume']);
						$tile = ['privacy' => $b, 'micVolume' => $payload['micVolume']];
						// RecordingMode-Variable existiert nur, wenn die Option einzeln aktiviert ist
						if (@$this->GetIDForIdent('RecordingMode') !== false) {
							$this->SetValue('RecordingMode', $payload['recordingMode']);
							$tile['recordingMode'] = $payload['recordingMode'];
						}
						$this->TileUpdate($tile);
						$this->schedulePrivApiUpdate();
					}
					break;
				case 'Preset':
					$this->SendDebug("UnifiPDevice", "Preset: goto slot " . json_encode($Value), 0);
					$error = $this->ptzGoto((int)$Value);
					if ($error !== '') {
						// Ausgaben ueber echo erscheinen als Rueckmeldung in der Visualisierung
						echo $error;
					}
					break;
				case 'UpdatePrivApi':
					$this->UpdatePrivApi();
					break;
				default:
					throw new Exception("Invalid Ident");
			}
		}

		/**
		 * Armiert den verzoegerten privAPI-Abruf (gesammelt nach WS-Aenderungen), aber nur,
		 * wenn noch keiner ansteht: ein erneutes SetTimerInterval wuerde den Countdown
		 * zuruecksetzen, und bei durchgehendem Event-Strom (z.B. Slider-Ziehen in der
		 * UniFi-App, haeufige Status-Updates) kaeme der Abruf sonst nie zur Ausfuehrung.
		 * So laeuft er garantiert spaetestens privApi_delay nach dem ersten Event.
		 */
		private function schedulePrivApiUpdate(): void
		{
			if ($this->GetBuffer('PrivApiPending') === '1') {
				return;
			}
			$this->SetBuffer('PrivApiPending', '1');
			$this->SetTimerInterval('UpdatePrivApi', self::$privApi_delay);
		}

		private function UpdatePrivApi()
		{
			$this->SetBuffer('PrivApiPending', '');
			$this->fetchPrivApiData();
			$this->SetTimerInterval('UpdatePrivApi', 0);
		}
	}
