import { useState } from 'react';
import { DeviceSettingsForm } from '@/components/device/device-settings-form';
import { ScannerTest } from '@/components/device/scanner-test';
import { useDeviceSettings } from '@/hooks/use-device-settings';
import AppLayout from '@/layouts/app-layout';
import { dashboard } from '@/routes';

/** S-75 Perangkat ini: the scanner test and the settings of this browser; nothing here reaches the server (IS-02, IS-23). */
export default function Device() {
    const saved = useDeviceSettings();
    // The test follows the gap being edited, so a new value can be tried before it is saved.
    const [trying, setTrying] = useState<number | null>(null);

    return (
        <AppLayout
            title="Perangkat ini"
            context="Pengaturan ini milik peramban di perangkat ini dan tidak disimpan di server."
            topBar="back"
            backHref={dashboard()}
            hideBottomBar
        >
            <div className="grid max-w-2xl gap-8">
                <ScannerTest gapMs={trying ?? saved.gapMs} />
                <DeviceSettingsForm onGapChange={setTrying} />
            </div>
        </AppLayout>
    );
}
