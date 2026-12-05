import ManageTwoFactor from '@/components/manage-two-factor';
import SettingsLayout from '@/layouts/settings-layout';

type Props = {
    twoFactorEnabled: boolean;
    requiresConfirmation: boolean;
};

export default function TwoFactor({ twoFactorEnabled, requiresConfirmation }: Props) {
    return (
        <SettingsLayout>
            <div>
                <ManageTwoFactor twoFactorEnabled={twoFactorEnabled} requiresConfirmation={requiresConfirmation} />
            </div>
        </SettingsLayout>
    );
}
