/**
 * Augment Window typings and add in properties provided by Gravity Forms, WordPress, etc.
 */
declare global {
	interface Window {
		GSProductConfigurator: any;
		GSProductConfiguratorFormEditor: any;
		GSProductConfiguratorFormEditorl10n: {
			wcAttributes: { [attributeName: string]: string };
			strings: { [key: string]: string };
			hasFeed: boolean;
		};
        do_callback?: ((...args: any[]) => void) | null;
	}
}

export {};
